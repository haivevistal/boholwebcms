<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

/**
 * Developer API names that changed in 2.10. When an extension or template fails to load because it still uses one,
 * the error shown in the admin says what to use instead. (Old hook names fail in HookManager::listen() with their own message.)
 */
final class RenamedApis
{
    /** Pattern in a PHP error message → what to say. */
    public const HINTS = [
        '/Class "(App\\\\Sdk\\\\)?Widget" not found/' => 'Widget:: was renamed to ContentBlock:: in BoholwebCMS 2.10 (ContentBlock::register(), ::area(), ::render() …).',
        '/undefined method App\\\\Sdk\\\\Panel::dashboardWidget\(\)/' => 'Panel::dashboardWidget() was renamed to Panel::dashboardCard() in BoholwebCMS 2.10.',
        '/undefined method App\\\\Sdk\\\\Panel::removeDashboardWidget\(\)/' => 'Panel::removeDashboardWidget() was renamed to Panel::removeDashboardCard() in BoholwebCMS 2.10.',
        '/undefined method App\\\\Sdk\\\\Panel::metaBox\(\)/' => 'Panel::metaBox() was renamed to Panel::editorPanel() in BoholwebCMS 2.10 (HTML inputs are now named editor_panel[…]).',
        '/undefined method App\\\\Sdk\\\\Panel::removeMetaBox\(\)/' => 'Panel::removeMetaBox() was renamed to Panel::removeEditorPanel() in BoholwebCMS 2.10.',
        '/Class "App\\\\Cms\\\\Admin\\\\ScreenOptions" not found/' => 'App\\Cms\\Admin\\ScreenOptions was renamed to App\\Cms\\Admin\\ViewOptions in BoholwebCMS 2.10 (in JavaScript: CMS.components.ViewOptions, CMS.saveViewOptions).',
        '/Class "App\\\\Cms\\\\Admin\\\\SiteHealth" not found/' => 'App\\Cms\\Admin\\SiteHealth was renamed to App\\Cms\\Admin\\SystemStatus in BoholwebCMS 2.10 (hooks system_status:tests and system_status:info).',
    ];

    /** The error message, followed by how to fix it when it comes from a renamed name. */
    public static function explain(string $message): string
    {
        foreach (self::HINTS as $pattern => $hint) {
            if (preg_match($pattern, $message)) {
                return $message.' — '.$hint;
            }
        }

        return $message;
    }
}
