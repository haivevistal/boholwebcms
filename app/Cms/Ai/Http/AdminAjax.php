<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Http;

use App\Cms\Ai\Agent\Agent;
use App\Cms\Ai\Agent\Store;
use App\Cms\Ai\Agent\Transcript;
use App\Cms\Ai\Ai;
use App\Cms\Ai\AiSettings;
use App\Cms\Ai\Build\ActivationException;
use App\Cms\Ai\Build\Activator;
use App\Cms\Ai\Providers\ProviderException;
use App\Cms\Ai\Providers\ProviderFactory;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Tools\ToolRegistry;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Respond;
use Illuminate\Http\Request;

/**
 * Admin AJAX handlers (CMS.adminAjax('bwai_…', data)). Every handler checks permissions itself.
 */
final class AdminAjax
{
    public const HANDLERS = [
        'bwai_bootstrap' => 'bootstrap',
        'bwai_new' => 'newConversation',
        'bwai_load' => 'load',
        'bwai_step' => 'step',
        'bwai_delete' => 'delete',
        'bwai_build_store' => 'buildStore',
        'bwai_activate' => 'activate',
        'bwai_activation_result' => 'activationResult',
        'bwai_decline' => 'decline',
        'bwai_rollback' => 'rollback',
        'bwai_discard' => 'discard',
        'bwai_settings_get' => 'settingsGet',
        'bwai_settings_save' => 'settingsSave',
        'bwai_connector_activate' => 'connectorActivate',
        'bwai_models' => 'models',
        'bwai_test' => 'test',
    ];

    public static function register(): void
    {
        foreach (self::HANDLERS as $handler => $method) {
            Hook::on('admin:ajax:'.$handler, function (Request $request) use ($method) {
                if (! Ai::enabled()) {
                    Respond::error(['message' => __('BoholwebAI is turned off.')], 404);
                }
                // Respond::* ends the request by throwing, so it stays outside the try.
                try {
                    $data = (new self())->{$method}($request);
                } catch (AjaxError $e) {
                    Respond::error(['message' => $e->getMessage()], $e->getCode() ?: 400);
                } catch (ProviderException|ActivationException|\App\Cms\Ai\Bridge\BridgeException|\InvalidArgumentException $e) {
                    Respond::error(['message' => $e->getMessage()], 422);
                } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    report($e);
                    Respond::error(['message' => __('BoholwebAI error: :msg', ['msg' => $e->getMessage()])], 500);
                }
                Respond::json($data);
            });
        }
    }

    private function store(): Store
    {
        return app(Store::class);
    }

    private function needUse(): void
    {
        if (! Ai::canUse()) {
            throw new AjaxError(__('You are not allowed to use BoholwebAI.'), 403);
        }
    }

    private function needManage(): void
    {
        if (! Ai::canManage()) {
            throw new AjaxError(__('You are not allowed to change BoholwebAI settings.'), 403);
        }
    }

    private function conversation(Request $r): array
    {
        $conv = $this->store()->conversation((int) $r->input('conversation_id'));
        if (! $conv || ((int) $conv['user_id'] !== (int) Account::id() && ! Ai::canManage())) {
            throw new AjaxError(__('Conversation not found.'), 404);
        }

        return $conv;
    }

    /* chat */

    public function bootstrap(Request $r): array
    {
        $this->needUse();
        $store = $this->store();
        $awaiting = array_values(array_filter($store->builds(30), fn ($b) => in_array($b['status'], ['awaiting_approval', 'testing'], true)));
        $provider = AiSettings::provider();

        return [
            'chat_enabled' => AiSettings::chatEnabled(),
            'configured' => AiSettings::configured(),
            'provider' => ['id' => $provider, 'label' => AiSettings::providers()[$provider]['label'] ?? $provider, 'model' => AiSettings::model()],
            'can_manage' => Ai::canManage(),
            'can_activate' => Account::can('templates.switch'),
            'settings_url' => Panel::pageUrl('boholwebai'),
            'conversations' => $store->conversations((int) Account::id()),
            'pending' => array_map(fn ($b) => Transcript::build($store->build((int) $b['id'])) + ['conversation_id' => $b['conversation_id']], $awaiting),
            'live_build' => Transcript::build($store->activeBuild()),
            'requirements' => app(TemplateBuilder::class)->requirements(),
        ];
    }

    public function newConversation(Request $r): array
    {
        $this->needUse();
        if (! AiSettings::configured()) {
            throw new AjaxError(__('Add an API key in Configuration → BoholwebAI first.'), 422);
        }
        $id = $this->store()->createConversation((int) Account::id(), AiSettings::provider(), AiSettings::model());

        return ['conversation_id' => $id] + $this->load(new Request(['conversation_id' => $id]));
    }

    public function load(Request $r): array
    {
        $this->needUse();
        $conv = $this->conversation($r);
        $store = $this->store();

        return [
            'conversation' => ['id' => (int) $conv['id'], 'title' => $conv['title'], 'provider' => $conv['provider'], 'model' => $conv['model']],
            'transcript' => Transcript::items($store->messages((int) $conv['id']), app(ToolRegistry::class)),
            'build' => Transcript::build($store->build((int) $conv['build_id'])),
            'actions' => array_column($conv['state']['pending']['client_calls'] ?? [], 'action'),
            'tokens' => ['in' => (int) $conv['tokens_in'], 'out' => (int) $conv['tokens_out']],
        ];
    }

    public function step(Request $r): array
    {
        $this->needUse();
        $conv = $this->conversation($r);
        @set_time_limit(max(180, (int) config('boholwebai.request_time_budget', 100) + 150));
        ignore_user_abort(true);

        $message = $r->input('message');
        $results = (array) $r->input('results', []);
        try {
            return app(Agent::class)->step((int) $conv['id'], is_string($message) ? mb_substr($message, 0, 20000) : null, $results);
        } catch (ProviderException $e) {
            return ['status' => 'error', 'message' => $e->getMessage()] + $this->load($r);
        }
    }

    public function delete(Request $r): array
    {
        $this->needUse();
        $conv = $this->conversation($r);
        $this->store()->deleteConversation((int) $conv['id']);

        return ['deleted' => true];
    }

    /* builds */

    private function buildId(Request $r): int
    {
        $id = (int) $r->input('build_id');
        if (! $id || ! $this->store()->build($id)) {
            throw new AjaxError(__('Build not found.'), 404);
        }

        return $id;
    }

    /** The chat built the template in the browser: save dist/template.js (+ .css) for the build's template. */
    public function buildStore(Request $r): array
    {
        $this->needUse();
        $conv = $this->conversation($r);
        $build = $this->store()->build((int) $conv['build_id']);
        if (! $build || ! $build['template_slug'] || $build['template_slug'] !== (string) $r->input('slug')) {
            throw new AjaxError(__('Build not found.'), 404);
        }
        if (in_array($build['status'], ['active', 'testing', 'activating'], true)) {
            throw new AjaxError(__('This template is live; ask BoholwebAI for changes in a new conversation.'), 409);
        }
        $ctx = app(Agent::class)->context($conv);
        $js = (string) $r->input('js', '');
        $css = (string) $r->input('css', '');

        return \App\Cms\Ai\Tools\TemplateTools::storeBrowserBuild($ctx, $js, $css);
    }

    public function activate(Request $r): array
    {
        $this->needUse();
        @set_time_limit(300);

        return app(Activator::class)->activate($this->buildId($r), (int) Account::id());
    }

    public function activationResult(Request $r): array
    {
        $this->needUse();
        $report = (array) $r->input('report', []);

        return app(Activator::class)->finish($this->buildId($r), (bool) $r->boolean('ok'), $report)
            + ['build' => Transcript::build($this->store()->build((int) $r->input('build_id')))];
    }

    public function decline(Request $r): array
    {
        $this->needUse();
        $id = $this->buildId($r);
        $b = $this->store()->build($id);
        if ($b['status'] === 'awaiting_approval') {
            $this->store()->updateBuild($id, ['status' => 'draft']);
            $this->store()->logBuild($id, 'Owner declined activation: '.mb_substr((string) $r->input('reason', ''), 0, 500));
        }

        return ['build' => Transcript::build($this->store()->build($id))];
    }

    public function rollback(Request $r): array
    {
        $this->needUse();
        $id = $this->buildId($r);
        app(Activator::class)->rollback($id);

        return ['build' => Transcript::build($this->store()->build($id))];
    }

    public function discard(Request $r): array
    {
        $this->needUse();
        $id = $this->buildId($r);
        app(Activator::class)->discard($id);

        return ['build' => Transcript::build($this->store()->build($id))];
    }

    /* settings */

    public function settingsGet(Request $r): array
    {
        $this->needManage();

        return [
            'settings' => AiSettings::forBrowser(),
            'requirements' => app(TemplateBuilder::class)->requirements(),
            'mcp_url' => url('/api/boholwebai/v1/mcp'),
            'api_keys_url' => url('/admin/profile'),
            'builds' => array_map(fn ($b) => ['id' => (int) $b['id'], 'template' => $b['template_slug'], 'status' => $b['status'], 'updated_at' => (string) $b['updated_at'], 'conversation_id' => $b['conversation_id']], $this->store()->builds(20)),
            'flexibuild' => app(\App\Cms\Ai\Bridge\CoreBridge::class)->flexibuild(),
            'connector' => self::connector(),
        ];
    }

    /**
     * "Connect Claude" (2.24.0): the bundled Boholweb MCP extension, which lets claude.ai (or Claude Code) use this
     * site — BoholwebAI's tools included — after the owner signs in and approves. It is off until turned on here or
     * under Extensions.
     */
    private static function connector(): array
    {
        $key = 'boholweb-mcp/boholweb-mcp.php';
        $installed = is_file(rtrim((string) config('cms.extensions_path'), '/').'/'.$key);
        $active = $installed && \App\Sdk\Extension::active('boholweb-mcp');

        return [
            'state' => $active ? 'active' : ($installed ? 'inactive' : 'missing'),
            'url' => url('/mcp'),
            'manage_url' => \App\Sdk\Panel::pageUrl('boholweb-mcp'),
            'extensions_url' => url('/admin/extensions'),
            'can_activate' => \App\Sdk\Account::can('extensions.activate'),
            'code_unlocked' => (bool) config('cms.mcp_code'),
        ];
    }

    public function connectorActivate(Request $r): array
    {
        $this->needManage();
        if (! \App\Sdk\Account::can('extensions.activate')) {
            throw new AjaxError(__('You are not allowed to turn on extensions.'), 403);
        }
        $key = 'boholweb-mcp/boholweb-mcp.php';
        $manager = app(\App\Cms\Extensions\ExtensionManager::class);
        if (! $manager->get($key)) {
            throw new AjaxError(__('The Boholweb MCP extension is not installed. Add it from Extensions → Add Extension.'), 404);
        }
        $manager->activate($key);

        return $this->settingsGet($r);
    }

    public function settingsSave(Request $r): array
    {
        $this->needManage();
        AiSettings::save((array) $r->input('settings', []));

        return $this->settingsGet($r);
    }

    /** A provider for the settings screen's Load models / Test buttons, using what is typed but not saved yet. */
    private function draftProvider(Request $r, ?string $model = null): \App\Cms\Ai\Providers\Provider
    {
        $provider = (string) $r->input('provider');
        $key = trim((string) $r->input('key', ''));
        $base = trim((string) $r->input('base_url', ''));
        if ($provider === 'ollama' && $base !== '') {
            if (! preg_match('#^https?://#i', $base)) {
                throw new AjaxError(__('The server address must start with http:// or https://'), 422);
            }

            return new \App\Cms\Ai\Providers\OllamaProvider($key ?: AiSettings::key('ollama'), $model ?: AiSettings::model('ollama') ?: 'x', $base, AiSettings::contextTokens());
        }

        $region = (($this->providerConfig($provider)['regions'] ?? null) && $base !== '') ? $base : null;

        return ProviderFactory::make($provider, $model ?: 'x', $key ?: null, $region);
    }

    private function providerConfig(string $provider): array
    {
        return (array) (AiSettings::providers()[$provider] ?? []);
    }

    public function models(Request $r): array
    {
        $this->needManage();

        return ['models' => $this->draftProvider($r)->listModels()];
    }

    public function test(Request $r): array
    {
        $this->needManage();
        $provider = (string) $r->input('provider');
        $model = trim((string) $r->input('model', '')) ?: AiSettings::model($provider);
        $key = trim((string) $r->input('key', ''));
        $start = microtime(true);
        if ($model === '') {
            throw new AjaxError(__('Pick a model first.'), 422);
        }
        $reply = $this->draftProvider($r, $model)
            ->send('You are a connection test. Reply with the single word OK.', [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Test']]]], [], 64);

        return ['ok' => true, 'reply' => mb_substr($reply->text(), 0, 100), 'model' => $model, 'ms' => (int) ((microtime(true) - $start) * 1000)];
    }
}
