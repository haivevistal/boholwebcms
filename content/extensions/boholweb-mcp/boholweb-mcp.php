<?php
/**
 * Extension Name: Boholweb MCP
 * Description: Connect your site to Claude as a connector, then ask Claude to build pages, menus and settings, or to find and fix problems in your extensions and templates.
 * Version: 1.1.0
 * Author: BoholwebWP
 * Author Website: https://boholwebwp.com
 * Website: https://boholwebcms.com/extensions/boholweb-mcp/
 * Requires CMS: 2.21.1
 * Requires PHP: 8.2
 * Translation Domain: boholweb-mcp
 * License: MIT
 * Tags: ai, mcp, claude, automation, developer tools
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 */

defined('CMS_LOADED') || exit;

const BWMCP_VERSION = '1.1.0';
const BWMCP_FILE = __FILE__;

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'BoholwebMcp\\')) {
        $file = __DIR__.'/src/'.str_replace('\\', '/', substr($class, 12)).'.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

BoholwebMcp\Plugin::boot();
