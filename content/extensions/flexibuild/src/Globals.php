<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Global styles (colour palette, typography, container, buttons, links, custom CSS).
 * The editor compiles them to CSS custom properties + rules and saves both.
 */

namespace FlexiBuild;

final class Globals
{
    public static function defaults(): array
    {
        return [
            'colors' => [
                ['id' => 'primary', 'name' => 'Primary', 'value' => '#5b4cf0'],
                ['id' => 'secondary', 'name' => 'Secondary', 'value' => '#0f172a'],
                ['id' => 'accent', 'name' => 'Accent', 'value' => '#f59e0b'],
                ['id' => 'text', 'name' => 'Text', 'value' => '#334155'],
                ['id' => 'heading', 'name' => 'Headings', 'value' => '#0f172a'],
                ['id' => 'muted', 'name' => 'Muted', 'value' => '#64748b'],
                ['id' => 'light', 'name' => 'Light background', 'value' => '#f6f7fb'],
                ['id' => 'border', 'name' => 'Border', 'value' => '#e2e8f0'],
                ['id' => 'white', 'name' => 'White', 'value' => '#ffffff'],
            ],
            'typography' => [
                'bodyFont' => 'Inter', 'headingFont' => 'Inter', 'baseSize' => '16px', 'lineHeight' => '1.65',
                'headingWeight' => '700', 'headingLineHeight' => '1.2', 'headingLetterSpacing' => '-0.01em',
                'h1' => '52px', 'h2' => '40px', 'h3' => '30px', 'h4' => '24px', 'h5' => '20px', 'h6' => '17px',
                'h1Mobile' => '36px', 'h2Mobile' => '30px', 'h3Mobile' => '24px',
            ],
            'layout' => ['containerWidth' => '1200px', 'sectionPaddingY' => '96px', 'sectionPaddingYMobile' => '64px', 'gutter' => '24px', 'gap' => '24px'],
            'buttons' => [
                'radius' => '10px', 'paddingY' => '14px', 'paddingX' => '26px', 'fontSize' => '15px', 'fontWeight' => '600',
                'primaryBg' => 'var(--flx-color-primary)', 'primaryColor' => '#ffffff', 'primaryHoverBg' => 'var(--flx-color-secondary)',
                'secondaryBg' => 'transparent', 'secondaryColor' => 'var(--flx-color-heading)', 'secondaryBorder' => 'var(--flx-color-border)',
            ],
            'links' => ['color' => 'var(--flx-color-primary)', 'hoverColor' => 'var(--flx-color-secondary)'],
            'customFonts' => [],
            'customCss' => '',
        ];
    }

    public static function get(): array
    {
        $saved = Compat::option('flexibuild_global', []);
        if (is_string($saved)) {
            $saved = Storage::decode($saved) ?: [];
        }
        $g = array_replace_recursive(self::defaults(), is_array($saved) ? $saved : []);
        if (isset($saved['customFonts']) && is_array($saved['customFonts'])) {
            $g['customFonts'] = self::cleanFonts($saved['customFonts']);
        }
        if (! empty($saved['colors']) && is_array($saved['colors'])) {
            $g['colors'] = array_values($saved['colors']);
        }

        return (array) Compat::process('flexibuild:globals', $g);
    }

    public static function save(array $settings, string $css, array $fonts): void
    {
        if (isset($settings['customFonts'])) {
            $settings['customFonts'] = self::cleanFonts((array) $settings['customFonts']);
        }
        $fonts = array_values(array_diff($fonts, array_column($settings['customFonts'] ?? [], 'family')));
        Compat::updateOption('flexibuild_global', $settings);
        Compat::updateOption('flexibuild_global_css', $css);
        Compat::updateOption('flexibuild_global_fonts', array_values(array_filter($fonts, 'is_string')));
        Compat::trigger('flexibuild:globals:saved', $settings);
    }

    public static function css(): string
    {
        $css = (string) Compat::option('flexibuild_global_css', '');

        return Pro::active() ? $css : Pro::stripCustomFonts($css);
    }

    public static function fonts(): array
    {
        $f = Compat::option('flexibuild_global_fonts', null);
        if (! is_array($f)) {
            $t = self::get()['typography'];
            $f = array_unique([$t['bodyFont'], $t['headingFont']]);
        }

        return array_values($f);
    }

    /** Uploaded font families (Global Styles → Fonts); never requested from Google Fonts. */
    public static function customFamilies(): array
    {
        return array_values(array_filter(array_map(fn ($f) => (string) ($f['family'] ?? ''), self::get()['customFonts'] ?? [])));
    }

    /** Keep only well-formed font entries whose files live in this site's upload folder. */
    public static function cleanFonts(array $fonts): array
    {
        $out = [];
        foreach ($fonts as $f) {
            $family = trim(preg_replace('/["<>\\\\;{}]/', '', (string) ($f['family'] ?? '')));
            if ($family === '') {
                continue;
            }
            $files = [];
            foreach ((array) ($f['files'] ?? []) as $file) {
                $url = (string) ($file['url'] ?? '');
                if (! preg_match('~/flexibuild/fonts/[a-z0-9-]+\.(woff2|woff|ttf|otf)$~', (string) parse_url($url, PHP_URL_PATH))) {
                    continue;
                }
                $files[] = [
                    'url' => $url,
                    'name' => mb_substr((string) ($file['name'] ?? ''), 0, 120),
                    'weight' => preg_match('/^[1-9]00$/', (string) ($file['weight'] ?? '')) ? (string) $file['weight'] : '400',
                    'style' => ($file['style'] ?? '') === 'italic' ? 'italic' : 'normal',
                ];
            }
            $out[] = ['id' => preg_replace('/[^a-z0-9]/i', '', (string) ($f['id'] ?? '')) ?: substr(md5($family), 0, 8), 'family' => $family, 'files' => $files];
        }

        return $out;
    }

    public static function systemFonts(): array
    {
        return ['inherit', 'system-ui', 'Arial', 'Helvetica', 'Georgia', 'Times New Roman', 'Verdana', 'Tahoma', 'Trebuchet MS', 'Courier New', 'monospace', 'serif', 'sans-serif'];
    }
}
