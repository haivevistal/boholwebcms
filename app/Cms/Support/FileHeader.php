<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Support;

/**
 * Reads extension file headers:
 *
 *   /**
 *    * Extension Name: Simple Shop
 *    * Description: Turns the site into a store.
 *    * Version: 1.0.0
 *    * Author: BoholWeb
 *    *\/
 */
class FileHeader
{
    /** A label may be a list of alternatives; the first one found wins. */
    public const EXTENSION_HEADERS = [
        'name' => 'Extension Name',
        'uri' => 'Website',
        'description' => 'Description',
        'version' => 'Version',
        'author' => 'Author',
        'author_uri' => 'Author Website',
        'requires' => 'Requires CMS',
        'requires_cms_max' => ['Requires CMS Max', 'Tested up to CMS'],
        'requires_php' => 'Requires PHP',
        'requires_extensions' => 'Requires Extensions',
        'license' => 'License',
        'update_uri' => 'Update Feed',
        'text_domain' => 'Translation Domain',
        'domain_path' => 'Translations Folder',
    ];

    public static function read(string $file, array $headers, int $bytes = 8192): array
    {
        if (! is_file($file) || ! is_readable($file)) {
            return array_fill_keys(array_keys($headers), '');
        }

        $handle = fopen($file, 'r');
        $data = (string) fread($handle, $bytes);
        fclose($handle);

        return self::parse($data, $headers);
    }

    public static function parse(string $data, array $headers): array
    {
        $data = str_replace("\r", "\n", $data);
        $out = [];

        foreach ($headers as $key => $labels) {
            $out[$key] = '';
            foreach ((array) $labels as $label) {
                if (preg_match('/^(?:[ \t]*<\?php)?[ \t\/*#@]*'.preg_quote($label, '/').':(.*)$/mi', $data, $m) && trim($m[1]) !== '') {
                    $out[$key] = trim(preg_replace('/\s*(?:\*\/|\?>).*/', '', $m[1]));
                    break;
                }
            }
        }

        return $out;
    }
}
