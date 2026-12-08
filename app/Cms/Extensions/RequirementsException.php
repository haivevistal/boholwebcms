<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use RuntimeException;

/** A package doesn't fit this site, or needs extensions that aren't installed or active. */
final class RequirementsException extends RuntimeException
{
    /**
     * @param list<string> $messages
     * @param list<array> $problems Requirements::check() entries
     * @param array|null $manifest the package being installed, when known
     */
    public function __construct(public readonly array $messages, public readonly array $problems = [], public readonly ?array $manifest = null)
    {
        parent::__construct(implode(' ', $messages));
    }

    /** Dependencies that are missing or too old: [slug => constraint]. */
    public function missing(): array
    {
        $out = [];
        foreach ($this->problems as $p) {
            if (in_array($p['code'] ?? '', ['missing', 'version'], true)) {
                $out[$p['slug']] = $p['constraint'] ?? '*';
            }
        }

        return $out;
    }
}
