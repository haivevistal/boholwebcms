<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

use App\Sdk\Hook;
use GraphQL\Error\DebugFlag;
use GraphQL\Error\FormattedError;
use GraphQL\GraphQL as Engine;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\DisableIntrospection;
use GraphQL\Validator\Rules\QueryComplexity;
use GraphQL\Validator\Rules\QueryDepth;
use Throwable;

/**
 * The GraphQL API at /graphql — off until Configuration → API → “Enable GraphQL API” is ticked.
 *
 * Requests: POST {"query": "…", "variables": {…}, "operationName": "…"} (or a list of them, a batch),
 * or GET /graphql?query=…&variables=… for queries. Answers: {"data": …, "errors": [{"message", "extensions": {"code", "status"}}]}.
 *
 * Limits (config/cms.php → graphql): query depth, complexity, batch size, query length.
 */
final class GraphQLServer
{
    private ?Schema $schema = null;

    /**
     * @param array<string, array> $entryTypes in-API entry types by name
     * @param array<string, array> $taxonomies in-API taxonomies by name
     * @param array{max_depth?:int, max_complexity?:int, max_batch?:int, max_query_bytes?:int, introspection?:bool, debug?:bool} $options
     */
    public function __construct(
        private RestCaller $rest,
        private array $entryTypes,
        private array $taxonomies,
        private array $options = [],
    ) {
    }

    /** Is the graphql-php library installed (composer)? */
    public static function available(): bool
    {
        return class_exists(Engine::class);
    }

    /** Ticked in Configuration → API (and not forced off with CMS_GRAPHQL_ENABLED=false). */
    public static function switchedOn(): bool
    {
        return (bool) \App\Sdk\Setting::get('graphql_enabled', false) && config('cms.graphql.enabled', true) !== false && config('cms.graphql.enabled', true) !== 'false';
    }

    /** The server for this request: in-API entry types and taxonomies, limits from config and Configuration → API. */
    public static function forRequest(\Illuminate\Http\Request $request): self
    {
        $types = array_filter(app(\App\Cms\Content\EntryTypeRegistry::class)->all(), fn ($t) => ! empty($t['in_api']));
        $taxonomies = array_filter(app(\App\Cms\Content\TaxonomyRegistry::class)->all(), fn ($t) => ! empty($t['in_api']));

        return new self(new LaravelRestCaller(app('router'), $request), $types, $taxonomies, [
            'max_depth' => (int) config('cms.graphql.max_depth', 12),
            'max_complexity' => (int) config('cms.graphql.max_complexity', 1000),
            'max_batch' => (int) config('cms.graphql.max_batch', 10),
            'max_query_bytes' => (int) config('cms.graphql.max_query_bytes', 100_000),
            'introspection' => (bool) \App\Sdk\Setting::get('graphql_introspection', true) || \App\Sdk\Account::can('settings.manage'),
            'debug' => (bool) config('app.debug'),
        ]);
    }

    public function schema(): Schema
    {
        if ($this->schema === null) {
            Hook::trigger('graphql:register');
            $this->schema = (new SchemaBuilder($this->rest, $this->entryTypes, $this->taxonomies))->build();
        }

        return $this->schema;
    }

    /**
     * Run one operation or a batch.
     *
     * @param array $body decoded request: {"query", "variables", "operationName"} or a list of those
     * @return array{0: array, 1: int} [response body, HTTP status]
     */
    public function handle(array $body, bool $isGet = false): array
    {
        if (array_is_list($body) && $body !== []) {
            $max = (int) ($this->options['max_batch'] ?? 10);
            if (count($body) > $max) {
                return [['errors' => [['message' => "A batch can have at most {$max} operations.", 'extensions' => ['code' => 'batch_too_large']]]], 400];
            }

            return [array_map(fn ($op) => is_array($op) ? $this->executeOne($op, $isGet) : ['errors' => [['message' => 'Each operation must be an object.']]], $body), 200];
        }

        $result = $this->executeOne($body, $isGet);

        return [$result, isset($result['data']) || ! isset($result['errors']) ? 200 : 400];
    }

    /** @return array{data?: mixed, errors?: list<array>} */
    public function executeOne(array $op, bool $isGet = false): array
    {
        $query = $op['query'] ?? null;
        if (! is_string($query) || trim($query) === '') {
            return ['errors' => [['message' => 'Send a GraphQL document as "query".', 'extensions' => ['code' => 'no_query']]]];
        }
        if (strlen($query) > (int) ($this->options['max_query_bytes'] ?? 100_000)) {
            return ['errors' => [['message' => 'The query is too long.', 'extensions' => ['code' => 'query_too_long']]]];
        }
        $variables = $op['variables'] ?? null;
        if (is_string($variables)) {
            $variables = json_decode($variables, true);
        }
        if ($variables !== null && ! is_array($variables)) {
            return ['errors' => [['message' => '"variables" must be an object.', 'extensions' => ['code' => 'bad_variables']]]];
        }
        // GET may only read (it can be cached and is easy to trigger from other sites).
        if ($isGet && $this->usedMutation($query, $op['operationName'] ?? null)) {
            return ['errors' => [['message' => 'Mutations must be sent with POST.', 'extensions' => ['code' => 'method_not_allowed']]]];
        }

        $rules = DocumentValidator::allRules();
        $rules[] = new QueryDepth((int) ($this->options['max_depth'] ?? 12));
        $rules[] = new QueryComplexity((int) ($this->options['max_complexity'] ?? 1000));
        if (empty($this->options['introspection'] ?? true)) {
            $rules[] = new DisableIntrospection(DisableIntrospection::ENABLED);
        }

        try {
            $schema = $this->schema();
            $result = Engine::executeQuery($schema, $query, null, null, $variables, is_string($op['operationName'] ?? null) ? $op['operationName'] : null, null, $rules);
            $debug = ! empty($this->options['debug']) ? DebugFlag::INCLUDE_DEBUG_MESSAGE : DebugFlag::NONE;
            $out = $result->setErrorFormatter(fn (Throwable $e) => FormattedError::createFromException($e))->toArray($debug);
        } catch (Throwable $e) {
            if (function_exists('report')) {
                report($e);
            }
            $out = ['errors' => [['message' => ! empty($this->options['debug']) ? $e->getMessage() : 'Internal server error.', 'extensions' => ['code' => 'internal_error']]]];
        }

        return (array) Hook::process('graphql:response', $out, $op);
    }

    /** Is the operation that would run a mutation? (GET may only read.) */
    private function usedMutation(string $query, mixed $operationName): bool
    {
        try {
            $doc = \GraphQL\Language\Parser::parse($query);
        } catch (Throwable) {
            return false;
        }
        $ops = array_values(array_filter(iterator_to_array($doc->definitions), fn ($d) => $d instanceof \GraphQL\Language\AST\OperationDefinitionNode));
        $chosen = null;
        foreach ($ops as $o) {
            if ($operationName === null || ($o->name?->value === $operationName)) {
                $chosen = $o;
                break;
            }
        }

        return $chosen !== null && $chosen->operation === 'mutation';
    }
}
