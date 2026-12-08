<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use Closure;

/**
 * One capability the AI can use. `server` tools run in PHP. `client` tools run in the owner's browser
 * (live previews, the Activate button); over MCP they use $mcpHandler instead.
 */
final class Tool
{
    /**
     * @param Closure(array $input, ToolContext $ctx): (array|string) $handler
     * @param Closure(array $input, ToolContext $ctx): (array|string)|null $mcpHandler
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $schema,
        public readonly Closure $handler,
        public readonly string $runs = 'server',
        public readonly string $label = '',
        public readonly bool $writes = false,
        public readonly ?Closure $mcpHandler = null,
    ) {
    }

    public static function schema(array $properties = [], array $required = []): array
    {
        $s = ['type' => 'object', 'properties' => $properties ?: new \stdClass()];
        if ($required) {
            $s['required'] = $required;
        }

        return $s;
    }

    public function definition(): array
    {
        return ['name' => $this->name, 'description' => $this->description, 'input_schema' => $this->schema];
    }
}
