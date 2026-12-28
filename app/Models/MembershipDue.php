<?php

namespace App\Models;

use App\Models\Concerns\TracksUsers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The fee one member owes for one month. What is paid is calculated by App\Services\Fees, never stored.
 *
 * @property CarbonImmutable $month
 * @property string $amount
 * @property string $waived_amount
 */
class MembershipDue extends Model
{
    use TracksUsers;

    /** Made because the month came. */
    public const SYSTEM = 'system';

    /** Made because someone paid before the month came, or kept only because it was paid in the old books. */
    public const ADVANCE = 'advance';

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'amount' => 'decimal:2', 'waived_amount' => 'decimal:2', 'waived_at' => 'datetime'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return HasMany<FeeAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(FeeAllocation::class);
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('member')->member->auditLabel().' – '.$this->month->format('m/Y');
    }
}
