<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai;

use App\Cms\Ai\Agent\Agent;
use App\Cms\Ai\Agent\Store;
use App\Cms\Ai\Bridge\CoreBridge;
use App\Cms\Ai\Bridge\DefaultCoreBridge;
use App\Cms\Ai\Build\Activator;
use App\Cms\Ai\Mcp\McpServer;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Template\TemplateFiles;
use App\Cms\Ai\Template\TemplateValidator;
use App\Cms\Ai\Tools\ToolRegistry;
use Illuminate\Support\ServiceProvider;

/**
 * BoholwebAI services. Registered in bootstrap/providers.php; booted by CmsServiceProvider (Ai::boot()).
 */
final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CoreBridge::class, function ($app) {
            $class = config('boholwebai.bridge', DefaultCoreBridge::class);
            $bridge = $app->make($class);
            if (! $bridge instanceof CoreBridge) {
                throw new \LogicException("{$class} must implement ".CoreBridge::class);
            }

            return $bridge;
        });
        $this->app->singleton(Store::class);
        $this->app->singleton(ToolRegistry::class);
        $this->app->singleton(TemplateValidator::class);
        $this->app->singleton(TemplateFiles::class, fn ($app) => new TemplateFiles(
            $app->make(CoreBridge::class)->templatesPath(),
            (int) config('boholwebai.template.max_file_bytes', 400_000),
            (int) config('boholwebai.template.max_files', 120),
        ));
        $this->app->singleton(TemplateBuilder::class, fn ($app) => new TemplateBuilder(
            $app->make(TemplateFiles::class), $app->make(TemplateValidator::class), base_path(),
        ));
        $this->app->bind(Agent::class, fn ($app) => new Agent(
            $app->make(Store::class), $app->make(ToolRegistry::class), $app->make(CoreBridge::class),
            $app->make(TemplateFiles::class), $app->make(TemplateBuilder::class),
        ));
        $this->app->bind(Activator::class, fn ($app) => new Activator(
            $app->make(Store::class), $app->make(CoreBridge::class), $app->make(TemplateFiles::class), $app->make(TemplateBuilder::class),
        ));
        $this->app->bind(McpServer::class, fn ($app, array $params) => new McpServer(
            $app->make(ToolRegistry::class), $app->make(Store::class), $app->make(CoreBridge::class),
            $app->make(TemplateFiles::class), $app->make(TemplateBuilder::class), (int) ($params['userId'] ?? 0),
        ));
    }
}
