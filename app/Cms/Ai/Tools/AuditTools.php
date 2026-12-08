<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Tools;

use App\Cms\Admin\SiteAudit;
use App\Sdk\Account;

/** Read-only site audit (Tools → Site Audit) and saving BoholwebAI's written report next to it. */
final class AuditTools
{
    /** @return list<Tool> */
    public static function tools(): array
    {
        return [
            new Tool(
                'site_audit',
                'Audit the whole site (read-only): updates needed for BoholwebCMS, extensions and templates; security; SEO (titles, '
                .'meta descriptions, headings, alt text, sitemap, robots.txt, duplicate titles, thin content); speed (load times, page '
                .'weight, compression, OPcache, caching, large images); the active template (built, errors, menus, widget areas, '
                .'requirements); extensions (errors, unmet requirements, missing manifests); and server details (PHP, database, web '
                .'server, disk, limits). Returns the findings by section with a 0–100 score. Use the last report unless the owner asks '
                .'for a fresh one or it is older than a day (fresh: true loads the pages again).',
                Tool::schema(['fresh' => ['type' => 'boolean', 'description' => 'Run a new audit instead of reading the last one.']]),
                fn (array $in, ToolContext $ctx) => self::audit($in, $ctx, true),
                label: 'Audit the site',
                mcpHandler: fn (array $in, ToolContext $ctx) => self::audit($in, $ctx, false),
            ),
            new Tool(
                'save_audit_report',
                'Save your written audit report (Markdown) next to the findings on Tools → Site Audit, where the owner can read, print '
                .'and download it. Write it for the site owner: a short verdict, then what to fix first (critical before recommended), '
                .'why each matters, and exactly where in the admin or how to fix it. Don\'t invent findings that are not in the audit.',
                Tool::schema(['report_markdown' => ['type' => 'string']], ['report_markdown']),
                function (array $in, ToolContext $ctx) {
                    self::assertAllowed();
                    $saved = self::service()->saveSummary((string) $in['report_markdown']);
                    if (! $saved) {
                        throw new ToolException('There is no audit to attach the report to. Run site_audit first.');
                    }

                    return ['ok' => true, 'url' => url('/admin/tools/site-audit'), 'note' => 'Saved. Tell the owner it is on Tools → Site Audit (Download and Print are there).'];
                },
                label: 'Save the audit report',
                writes: true,
            ),
        ];
    }

    private static function service(): SiteAudit
    {
        return function_exists('app') ? app(SiteAudit::class) : new SiteAudit();
    }

    private static function assertAllowed(): void
    {
        if (! Account::can('settings.manage')) {
            throw new ToolException('Only administrators (settings.manage) can audit the site.');
        }
    }

    private static function audit(array $in, ToolContext $ctx, bool $browser): array|string
    {
        self::assertAllowed();
        $audit = self::service();
        $last = $audit->last();
        $stale = ! $last || strtotime((string) $last['generated_at']) < time() - 86400;
        if (empty($in['fresh']) && ! $stale) {
            return SiteAudit::toText($last);
        }
        if ($browser && $ctx->source === 'chat') {
            // The owner's browser loads the pages (as a visitor) and runs the audit; the text comes back as the result.
            return ['__client' => ['type' => 'site_audit', 'targets' => $audit->targets()]];
        }

        return SiteAudit::toText($audit->run());
    }
}
