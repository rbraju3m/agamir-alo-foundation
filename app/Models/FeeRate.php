<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The monthly fee of a member type from one month on. Change rates only through App\Services\Fees.
 *
 * @property CarbonImmutable $effective_from
 * @property bool $is_applicable
 * @property string $amount
 */
class FeeRate extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['effective_from' => 'immutable_date', 'is_applicable' => 'boolean', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<MemberType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MemberType::class, 'member_type_id');
    }

    public function auditModule(): string
    {
        return 'fees';
    }

    public function auditLabel(): string
    {
        return $this->loadMissing('type')->type->name_bn.' – '.$this->effective_from->format('m/Y');
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return ['member_type_id'];
    }
}
