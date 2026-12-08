<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Console\Commands;

use App\Cms\Extensions\TemplateManager;
use Illuminate\Console\Command;

/**
 *   php artisan cms:template list
 *   php artisan cms:template activate minimal
 */
class TemplateCommand extends Command
{
    protected $signature = 'cms:template {action=list : list|activate} {template?}';

    protected $description = 'Manage CMS templates from the command line';

    public function handle(TemplateManager $templates): int
    {
        if ($this->argument('action') === 'activate') {
            $templates->switch((string) $this->argument('template'));
            $this->components->info('Activated template '.$this->argument('template'));

            return self::SUCCESS;
        }

        $active = $templates->activeSlug();
        $this->table(['Slug', 'Name', 'Version', 'Parent', 'Status'], collect($templates->all())->map(fn ($t) => [
            $t['slug'], $t['name'], $t['version'], $t['parent'] ?? '—', $t['slug'] === $active ? '<info>active</info>' : '',
        ])->values());

        return self::SUCCESS;
    }
}
