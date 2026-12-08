<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

/** A REST answer: the decoded JSON and, for lists, the totals from X-Total-Count / X-Total-Pages. */
final class RestResult
{
    public function __construct(
        public readonly mixed $data,
        public readonly int $status = 200,
        public readonly ?int $total = null,
        public readonly ?int $pages = null,
    ) {
    }
}
