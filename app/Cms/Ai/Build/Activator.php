<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Build;

use App\Cms\Ai\Agent\Store;
use App\Cms\Ai\Bridge\CoreBridge;
use App\Cms\Ai\Preview;
use App\Cms\Ai\Template\TemplateBuilder;
use App\Cms\Ai\Template\TemplateFiles;
use App\Sdk\Account;
use App\Sdk\Content;
use App\Sdk\Hook;
use Illuminate\Support\Facades\Storage;

/**
 * Takes an approved build live and can put everything back:
 *   approve → snapshot → activate template → publish pages → menus → widgets → front page → (browser) live test
 *   live test fails, or the owner clicks Roll back → restore the snapshot, pages back to draft, new menus removed.
 */
final class Activator
{
    public function __construct(
        private Store $store,
        private CoreBridge $bridge,
        private TemplateFiles $files,
        private TemplateBuilder $builder,
    ) {
    }

    /** What activation will change, for the approval card. */
    public static function describe(array $build, CoreBridge $bridge): array
    {
        $plan = $build['plan'];
        $locations = $bridge->menuLocations($build['template_slug']);
        $areas = $bridge->widgetAreas($build['template_slug']);

        return [
            'template' => ['from' => $bridge->activeTemplate(), 'to' => $build['template_slug'], 'name' => $plan['template_name'] ?? null],
            'pages' => array_map(fn ($p) => ['id' => $p['id'], 'title' => $p['title'], 'path' => $p['path'] ?? '', 'editor' => $p['builder'] ?? 'standard'], $plan['pages']),
            'menus' => array_map(fn ($loc, $m) => ['location' => $locations[$loc] ?? $loc, 'name' => $m['name'], 'items' => count($m['items'])], array_keys($plan['menus']), array_values($plan['menus'])),
            'widgets' => array_map(fn ($area, $w) => ['area' => $areas[$area] ?? $area, 'count' => count($w)], array_keys($plan['widgets']), array_values($plan['widgets'])),
            'reading' => $plan['reading'],
        ];
    }

    private function assertAllowed(): void
    {
        if (! Account::can('templates.switch')) {
            throw new ActivationException(__('You need the "templates.switch" permission to activate a template.'));
        }
    }

    /**
     * Apply the build. Returns what the browser must do next (live probe + FlexiBuild compile).
     */
    public function activate(int $buildId, int $userId): array
    {
        $this->assertAllowed();
        $build = $this->store->build($buildId) ?? throw new ActivationException(__('Build not found.'));
        if ($build['status'] !== 'awaiting_approval') {
            throw new ActivationException(__('This build is :status, not waiting for approval.', ['status' => $build['status']]));
        }
        $slug = (string) $build['template_slug'];
        if (! $this->files->isAiTemplate($slug) || ! is_file($this->files->dir($slug).'/dist/template.js')) {
            throw new ActivationException(__('The template ":slug" is missing or not built.', ['slug' => $slug]));
        }
        $check = $this->builder->check($slug);
        if ($check['errors']) {
            throw new ActivationException(__('The template no longer passes its checks: :e', ['e' => implode(' ', array_slice($check['errors'], 0, 3))]));
        }

        $previous = $this->store->activeBuild();
        $snapshot = $this->bridge->snapshot();
        $this->store->updateBuild($buildId, ['status' => 'activating', 'snapshot' => $snapshot]);
        $this->store->logBuild($buildId, 'Owner approved activation.');
        Hook::trigger('boholwebai:activating', $build);

        $plan = $build['plan'];
        $applied = ['published' => [], 'menus_created' => [], 'menus_touched' => []];
        $existingMenuIds = array_map(fn ($m) => (string) $m['id'], $snapshot['menus'] ?? []);

        try {
            $this->bridge->activateTemplate($slug);
            $this->store->logBuild($buildId, "Template {$slug} activated (was {$snapshot['template']}).");

            foreach ($plan['pages'] as $p) {
                Content::save(['id' => (int) $p['id'], 'status' => 'publish']);
                $applied['published'][] = (int) $p['id'];
            }
            if ($applied['published']) {
                $this->store->logBuild($buildId, 'Published '.count($applied['published']).' page(s).');
            }

            foreach ($plan['menus'] as $location => $menu) {
                $id = $this->bridge->saveMenu($menu['name'], $location, $menu['items']);
                if (in_array((string) $id, $existingMenuIds, true)) {
                    $applied['menus_touched'][] = $id;
                } else {
                    $applied['menus_created'][] = $id;
                }
                $this->store->logBuild($buildId, "Menu \"{$menu['name']}\" assigned to {$location}.");
            }

            foreach ($plan['widgets'] as $area => $widgets) {
                $this->bridge->saveWidgets($area, $widgets);
                $this->store->logBuild($buildId, count($widgets)." widget(s) placed in {$area}.");
            }

            if (! empty($plan['reading'])) {
                $r = $plan['reading'];
                $this->bridge->setReading($r['mode'], $r['front_page_id'] ?? null, $r['blog_page_id'] ?? null);
                $this->store->logBuild($buildId, 'Front page set to '.($r['mode'] === 'page' ? 'page #'.$r['front_page_id'] : 'latest entries').'.');
            }
        } catch (\Throwable $e) {
            $plan['applied'] = $applied;
            $this->store->updateBuild($buildId, ['plan' => $plan]);
            $this->rollback($buildId, 'Activation failed: '.$e->getMessage(), 'failed');
            throw new ActivationException(__('Activation failed and the site was switched back: :msg', ['msg' => $e->getMessage()]), 0, $e);
        }

        $plan['applied'] = $applied;
        $plan['previous_build_id'] = $previous['id'] ?? null;
        $this->store->updateBuild($buildId, ['status' => 'testing', 'plan' => $plan, 'activated_at' => now()]);
        Hook::trigger('boholwebai:activated', $this->store->build($buildId));

        // The browser now renders the live site with the probe, and lets FlexiBuild compile the new pages.
        $paths = ['/'];
        foreach (array_slice($plan['pages'], 0, 8) as $p) {
            $paths[] = $p['path'] ?: '/';
        }
        $paths[] = '/bwai-not-found-'.$buildId;
        $compile = [];
        foreach ($plan['pages'] as $p) {
            if (($p['builder'] ?? '') === 'flexibuild' && ($url = $this->bridge->flexibuildEditorUrl((int) $p['id']))) {
                $compile[] = ['id' => (int) $p['id'], 'title' => $p['title'], 'url' => $url.(str_contains($url, '?') ? '&' : '?').'bwai_compile=1'];
            }
        }

        return [
            'type' => 'live_test',
            'build_id' => $buildId,
            'template' => $slug,
            'compile' => $compile,
            'pages' => array_map(fn ($path) => ['path' => $path, 'url' => Preview::probeUrl($path, $userId)], array_values(array_unique($paths))),
            'viewports' => [['name' => 'desktop', 'width' => 1280, 'height' => 800], ['name' => 'mobile', 'width' => 390, 'height' => 844]],
        ];
    }

    /** The browser reports the live test. */
    public function finish(int $buildId, bool $ok, array $report): array
    {
        $build = $this->store->build($buildId) ?? throw new ActivationException(__('Build not found.'));
        if ($build['status'] !== 'testing') {
            return ['status' => $build['status']];
        }
        $plan = $build['plan'];
        $plan['live_test'] = ['ok' => $ok, 'report' => $report, 'at' => time()];
        $this->store->updateBuild($buildId, ['plan' => $plan]);

        if ($ok) {
            // The build that was live before is superseded.
            if (! empty($plan['previous_build_id'])) {
                $this->store->updateBuild((int) $plan['previous_build_id'], ['status' => 'superseded']);
            }
            $this->store->updateBuild($buildId, ['status' => 'active']);
            $this->store->logBuild($buildId, 'Live test passed. The new site is live.');
            Hook::trigger('boholwebai:live', $this->store->build($buildId));

            return ['status' => 'active'];
        }

        $this->rollback($buildId, 'Live test failed — switched back automatically.');

        return ['status' => 'rolled_back'];
    }

    /** Put the site back the way it was before this build was activated. */
    public function rollback(int $buildId, string $reason = 'Rolled back by the owner.', string $status = 'rolled_back'): void
    {
        $build = $this->store->build($buildId) ?? throw new ActivationException(__('Build not found.'));
        if (! in_array($build['status'], ['activating', 'testing', 'active'], true)) {
            throw new ActivationException(__('Only an activated build can be rolled back.'));
        }
        $this->assertAllowed();
        $errors = [];
        $applied = $build['plan']['applied'] ?? [];

        try {
            if ($build['snapshot']) {
                $this->bridge->restore($build['snapshot']);
            }
        } catch (\Throwable $e) {
            $errors[] = 'restore: '.$e->getMessage();
        }
        foreach ($applied['published'] ?? array_column($build['plan']['pages'], 'id') as $id) {
            try {
                Content::save(['id' => (int) $id, 'status' => 'draft']);
            } catch (\Throwable $e) {
                $errors[] = "page {$id}: ".$e->getMessage();
            }
        }
        foreach ($applied['menus_created'] ?? [] as $menuId) {
            try {
                $this->bridge->deleteMenu($menuId);
            } catch (\Throwable $e) {
                $errors[] = "menu {$menuId}: ".$e->getMessage();
            }
        }

        $this->store->updateBuild($buildId, ['status' => $status]);
        $this->store->logBuild($buildId, $reason.($errors ? ' Problems: '.implode('; ', $errors) : ''), $errors ? 'warning' : 'info');
        Hook::trigger('boholwebai:rolled_back', $this->store->build($buildId), $errors);
    }

    /** Throw a draft away: its template folder, its pages and its placeholder images. */
    public function discard(int $buildId): void
    {
        $build = $this->store->build($buildId) ?? throw new ActivationException(__('Build not found.'));
        if (in_array($build['status'], ['activating', 'testing', 'active'], true)) {
            throw new ActivationException(__('Roll this build back before discarding it.'));
        }
        $slug = $build['template_slug'];
        if ($slug && $this->files->isAiTemplate($slug) && $this->bridge->activeTemplate() !== $slug) {
            $this->files->removeTemplate($slug);
        }
        foreach ($build['plan']['pages'] as $p) {
            try {
                Content::save(['id' => (int) $p['id'], 'status' => 'trash']);
            } catch (\Throwable) {
            }
        }
        foreach ($build['plan']['images'] ?? [] as $img) {
            Storage::disk('public')->delete($img);
        }
        $this->store->updateBuild($buildId, ['status' => 'discarded']);
        $this->store->logBuild($buildId, 'Draft discarded.');
    }
}
