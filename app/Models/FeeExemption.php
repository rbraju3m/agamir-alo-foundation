<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Months in which a member owes no fee. Change exemptions only through App\Services\Fees.
 *
 * @property CarbonImmutable $from_month
 * @property CarbonImmutable|null $to_month
 */
class FeeExemption extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['from_month' => 'immutable_date', 'to_month' => 'immutable_date'];
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function covers(string $month): bool
    {
        return $this->from_month->toDateString() <= $month && ($this->to_month === null || $month <= $this->to_month->toDateString());
    }

    public function auditModule(): string
    {
        return 'fees';
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('member')->member->auditLabel();
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return ['member_id', 'approved_by'];
    }
}
