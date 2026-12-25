<?php

namespace App\Models;

use App\Models\Concerns\IsChoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** General, Silent and so on. Not a committee position or a team role. */
class MemberType extends Model
{
    use IsChoice;

    protected $guarded = [];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'sort_order' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function isUsed(): bool
    {
        return $this->members()->exists() || FeeRate::query()->where('member_type_id', $this->id)->exists()
            || MemberTypeHistory::query()->where('from_type_id', $this->id)->orWhere('to_type_id', $this->id)->exists();
    }

    public function auditModule(): string
    {
        return 'setup';
    }
}
