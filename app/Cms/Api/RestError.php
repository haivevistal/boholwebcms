<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Api;

use App\Sdk\Account;
use Illuminate\Http\JsonResponse;

/**
 * An API error, sent as
 *   {"error": {"code": "forbidden", "message": "…", "status": 403, "details": {…}}}
 */
class RestError
{
    public function __construct(
        public string $code,
        public string $message,
        public int $status = 400,
        public array $details = [],
    ) {}

    public static function forbidden(string $message = 'You don’t have permission for this.'): static
    {
        return new static(Account::loggedIn() ? 'forbidden' : 'unauthenticated', __($message), Account::loggedIn() ? 403 : 401);
    }

    public static function notFound(string $what = 'item'): static
    {
        return new static('not_found', __('Not found.'), 404, ['item' => $what]);
    }

    public function toResponse(): JsonResponse
    {
        return response()->json(['error' => array_filter(['code' => $this->code, 'message' => $this->message, 'status' => $this->status, 'details' => $this->details ?: null], fn ($v) => $v !== null)], $this->status);
    }
}
