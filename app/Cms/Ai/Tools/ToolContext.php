<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Cms\Ai\Agent\Store;
use App\Cms\Ai\Bridge\CoreBridge;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Template\TemplateFiles;

final class ToolContext
{
    public function __construct(
        public readonly int $buildId,
        public readonly ?int $conversationId,
        public readonly int $userId,
        public readonly string $source,          // chat | mcp
        public readonly Store $store,
        public readonly CoreBridge $bridge,
        public readonly TemplateFiles $files,
        public readonly TemplateBuilder $builder,
    ) {
    }

    public function build(): array
    {
        return $this->store->build($this->buildId) ?? throw new ToolException('This build no longer exists.');
    }

    public function plan(): array
    {
        return $this->build()['plan'];
    }

    public function savePlan(array $plan): void
    {
        $this->store->updateBuild($this->buildId, ['plan' => $plan]);
    }

    public function templateSlug(): ?string
    {
        return $this->build()['template_slug'] ?? null;
    }

    /** The build's own template; tools that write refuse any other. */
    public function requireTemplate(?string $slug = null): string
    {
        $own = $this->templateSlug();
        if (! $own) {
            throw new ToolException('No template yet. Call create_template first.');
        }
        if ($slug !== null && $slug !== '' && $slug !== $own) {
            throw new ToolException("This build works on \"{$own}\"; it can't change \"{$slug}\".");
        }

        return $own;
    }

    public function log(string $message, string $level = 'info'): void
    {
        $this->store->logBuild($this->buildId, $message, $level);
    }
}
