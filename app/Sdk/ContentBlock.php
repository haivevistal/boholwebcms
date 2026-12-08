<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\ContentBlocks\ContentBlockManager;

/**
 * Content blocks for Design and Branding → Content Blocks.
 *
 *   ContentBlock::register('hello', [
 *       'name' => 'Hello', 'description' => 'Says hello.',
 *       'fields' => [['name' => 'title', 'label' => 'Title', 'type' => 'text', 'default' => 'Hi']],
 *       'render' => fn (array $settings) => '<p>Hello!</p>',
 *   ]);
 */
final class ContentBlock
{
    public static function register(string $type, array $definition): void
    {
        app(ContentBlockManager::class)->register($type, $definition);
    }

    public static function unregister(string $type): void
    {
        app(ContentBlockManager::class)->unregister($type);
    }

    /** A block area besides the template's regions (print it with ContentBlock::render()). */
    public static function area(string $id, string $name, string $description = ''): void
    {
        app(ContentBlockManager::class)->registerArea($id, $name, $description);
    }

    /** Does the area have at least one content block? */
    public static function filled(string $area): bool
    {
        return app(ContentBlockManager::class)->has($area);
    }

    /** HTML of an area's content blocks. */
    public static function render(string $area, array $context = []): string
    {
        return app(ContentBlockManager::class)->render($area, $context);
    }
}
