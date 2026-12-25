<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The part of a payment that covers one month.
 *
 * @property string $amount
 */
class FeeAllocation extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'released_at' => 'datetime'];
    }

    /** @return BelongsTo<MembershipDue, $this> */
    public function due(): BelongsTo
    {
        return $this->belongsTo(MembershipDue::class, 'membership_due_id');
    }
}
