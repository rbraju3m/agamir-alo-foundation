<?php

namespace App\Models;

use App\Enums\ReversalStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone asks to reverse a posted entry, and someone else decides (rule F14).
 *
 * @property CarbonInterface $created_at
 */
class ReversalRequest extends Model
{
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => ReversalStatus::class, 'decided_at' => 'datetime'];
    }

    /** @param  Builder<static>  $query */
    public function scopeWaiting(Builder $query): void
    {
        $query->where('status', ReversalStatus::Waiting);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
