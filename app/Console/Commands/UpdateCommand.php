<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Console\Commands;

use App\Cms\Updates\UpdateManager;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;
use Throwable;

/**
 *   php artisan cms:update --check      # just look for a new version
 *   php artisan cms:update              # download, verify and install it
 *   php artisan cms:update --rollback   # restore the previous version's files
 */
class UpdateCommand extends Command
{
    protected $signature = 'cms:update
        {--check : Only check whether a new version is available}
        {--force : Do not ask for confirmation}
        {--finish : (internal) run the second half of an update with the new code}
        {--rollback : Restore the files of the version before the last update}';

    protected $description = 'Update BoholwebCMS to the latest signed release';

    public function handle(UpdateManager $updates): int
    {
        try {
            if ($this->option('finish')) {
                $result = $updates->finish(null);
                $this->components->info(config('cms.name')." updated from {$result['from']} to {$result['to']}.");

                return self::SUCCESS;
            }

            if ($this->option('rollback')) {
                if (! $this->option('force') && ! $this->confirm('Restore the files of the previous version? Database changes are not reverted.', false)) {
                    return self::SUCCESS;
                }
                $version = $updates->rollback();
                $this->components->info("Files restored to version {$version}.");

                return self::SUCCESS;
            }

            $this->components->twoColumnDetail('Installed version', $updates->currentVersion());
            $state = $updates->check(true);
            if ($state['error']) {
                $this->components->error($state['error']);

                return self::FAILURE;
            }
            $available = $updates->available();
            $this->components->twoColumnDetail('Latest version', $state['manifest']['version'] ?? '?');
            if (! $available) {
                $this->components->info('You have the latest version.');

                return self::SUCCESS;
            }
            if ($available['changelog']) {
                $this->newLine();
                $this->line($available['changelog']);
                $this->newLine();
            }
            if ($problems = $updates->problems($available)) {
                foreach ($problems as $p) {
                    $this->components->warn($p);
                }

                return self::FAILURE;
            }
            if ($this->option('check')) {
                return self::SUCCESS;
            }
            if (! $this->option('force') && ! $this->confirm("Update to {$available['version']} now? (Back up your database first.)", true)) {
                return self::SUCCESS;
            }

            try {
                $updates->install();
            } finally {
                foreach ($updates->log() as $entry) {
                    $this->components->twoColumnDetail($entry['step'], $entry['ok'] ? '<fg=green;options=bold>DONE</>' : '<fg=red;options=bold>FAILED</>');
                }
            }

            // Run migrations etc. in a fresh PHP process so the new code is used.
            $process = new Process([PHP_BINARY, base_path('artisan'), 'cms:update', '--finish'], base_path(), null, null, 900);
            $process->run(fn ($type, $buffer) => $this->output->write($buffer));

            return $process->isSuccessful() ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
