<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\GraphQL;

use GraphQL\Error\ClientAware;
use GraphQL\Error\ProvidesExtensions;
use RuntimeException;

/**
 * A REST error ({"error": {"code", "message", "status"}}) passed on to the GraphQL client:
 *   {"message": "You don’t have permission to edit this.", "extensions": {"code": "forbidden", "status": 403}}
 */
class RestCallException extends RuntimeException implements ClientAware, ProvidesExtensions
{
    public function __construct(string $message, public readonly string $errorCode = 'error', public readonly int $status = 400, public readonly array $details = [])
    {
        parent::__construct($message, $status);
    }

    public function isClientSafe(): bool
    {
        return true;
    }

    public function getExtensions(): ?array
    {
        return array_filter(['code' => $this->errorCode, 'status' => $this->status] + array_intersect_key($this->details, ['params' => 1]), fn ($v) => $v !== null && $v !== []);
    }
}
