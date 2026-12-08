<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduledAction extends Model
{
    public const STATUSES = [
        'pending' => 'Pending',
        'running' => 'In-progress',
        'complete' => 'Complete',
        'failed' => 'Failed',
        'canceled' => 'Canceled',
    ];

    protected $fillable = ['hook', 'args', 'args_hash', 'group', 'status', 'scheduled_at', 'interval', 'priority', 'attempts', 'claim', 'last_attempt_at'];

    protected function casts(): array
    {
        return [
            'args' => 'array',
            'scheduled_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'interval' => 'integer',
            'priority' => 'integer',
            'attempts' => 'integer',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ScheduledActionLog::class, 'action_id');
    }

    public function log(string $message): void
    {
        $this->logs()->create(['message' => mb_substr($message, 0, 2000), 'created_at' => now()]);
    }
}
