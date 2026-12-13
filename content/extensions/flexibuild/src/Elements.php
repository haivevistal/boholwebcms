<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Registry for elements added from PHP. They appear in the editor's Add panel, use the
 * generic Design controls, and are rendered on the server (also for the editor preview).
 *
 *     Hook::on('flexibuild:elements:register', function () {
 *         FlexiBuild::element('shop-price', [
 *             'name' => 'Product Price', 'category' => 'Shop', 'icon' => 'tag',
 *             'controls' => [['name' => 'prefix', 'label' => 'Prefix', 'type' => 'text', 'default' => 'Only ']],
 *             'render' => fn (array $content, array $ctx) => e($content['prefix']).'₱'.Content::meta($ctx['entry']['id'], 'price'),
 *         ]);
 *     });
 */

namespace FlexiBuild;

final class Elements
{
    private static array $elements = [];
    private static bool $loaded = false;

    public static function register(string $type, array $args): void
    {
        $type = preg_replace('/[^a-z0-9_-]/', '', strtolower($type));
        if ($type === '' || empty($args['render']) || ! is_callable($args['render'])) {
            return;
        }
        self::$elements[$type] = $args + [
            'name' => ucwords(str_replace(['-', '_'], ' ', $type)),
            'category' => 'Extensions',
            'icon' => 'puzzle',
            'description' => '',
            'container' => false,
            'controls' => [],
            'targets' => [],
            'defaults' => [],
        ];
    }

    public static function unregister(string $type): void
    {
        unset(self::$elements[$type]);
    }

    public static function all(): array
    {
        if (! self::$loaded) {
            self::$loaded = true;
            Compat::trigger('flexibuild:elements:register');
        }

        return (array) Compat::process('flexibuild:elements', self::$elements);
    }

    /** Definitions sent to the editor (without the callbacks). */
    public static function forEditor(): array
    {
        $out = [];
        foreach (self::all() as $type => $el) {
            $defaults = (array) $el['defaults'];
            foreach ((array) $el['controls'] as $c) {
                if (isset($c['name']) && array_key_exists('default', $c) && ! array_key_exists($c['name'], $defaults)) {
                    $defaults[$c['name']] = $c['default'];
                }
            }
            $out[] = [
                'type' => $type, 'name' => $el['name'], 'category' => $el['category'], 'icon' => $el['icon'],
                'description' => $el['description'], 'container' => (bool) $el['container'],
                'controls' => array_values((array) $el['controls']), 'targets' => array_values((array) $el['targets']),
                'defaults' => $defaults, 'server' => true,
            ];
        }

        return $out;
    }

    public static function render(string $type, array $content, array $settings, array $ctx, string $inner = ''): string
    {
        $el = self::all()[$type] ?? null;
        if (! $el) {
            return '';
        }

        return (string) call_user_func($el['render'], $content, $ctx, $inner, $settings);
    }
}
