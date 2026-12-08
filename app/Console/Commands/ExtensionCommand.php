<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Console\Commands;

use App\Cms\Extensions\ExtensionManager;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Console\Command;
use Throwable;

/**
 *   php artisan cms:extension list
 *   php artisan cms:extension activate simple-shop
 *   php artisan cms:extension deactivate simple-shop/simple-shop.php
 *   php artisan cms:extension make "My Extension"
 */
class ExtensionCommand extends Command
{
    protected $signature = 'cms:extension {action=list : list|activate|deactivate|delete|make} {extension? : extension folder, key or (for make) name}
        {--demo-content : Ask the extension to create demo content after activation (triggers "install:demo_content")}';

    protected $description = 'Manage CMS extensions from the command line';

    public function handle(ExtensionManager $extensions): int
    {
        if (! Site::installed()) {
            $this->error('Run `php artisan cms:install` first.');

            return self::FAILURE;
        }

        $action = $this->argument('action');

        if ($action === 'list') {
            $this->table(['Key', 'Name', 'Version', 'Status'], collect($extensions->all())->map(fn ($p) => [
                $p['key'], $p['name'], $p['version'], $extensions->isActive($p['key']) ? '<info>active</info>' : 'inactive',
            ])->values());

            return self::SUCCESS;
        }

        if ($action === 'make') {
            $key = $extensions->scaffold((string) $this->argument('extension'));
            $this->components->info("Created content/extensions/{$key}");

            return self::SUCCESS;
        }

        $key = $this->resolveKey($extensions, (string) $this->argument('extension'));
        if (! $key) {
            $this->error('Extension not found.');

            return self::FAILURE;
        }

        try {
            match ($action) {
                'activate' => $extensions->activate($key),
                'deactivate' => $extensions->deactivate($key),
                'delete' => $extensions->delete($key),
                default => throw new \InvalidArgumentException("Unknown action {$action}"),
            };
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($action === 'activate' && $this->option('demo-content')) {
            Hook::trigger('install:demo_content', $key);
        }

        $this->components->info(ucfirst($action).'d '.$key);

        return self::SUCCESS;
    }

    protected function resolveKey(ExtensionManager $extensions, string $input): ?string
    {
        if ($extensions->get($input)) {
            return $input;
        }
        foreach ($extensions->all() as $key => $extension) {
            if ($extension['slug'] === $input) {
                return $key;
            }
        }

        return null;
    }
}
