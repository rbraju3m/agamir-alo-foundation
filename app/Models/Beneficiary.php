<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use App\Support\Digits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A person who receives help. Only users with beneficiaries.view may know who it is. */
class Beneficiary extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    protected $hidden = ['nid_encrypted', 'nid_hash'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['nid_encrypted' => 'encrypted'];
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);
        $digits = Digits::toLatin($search);

        $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->whereLike('name', "%{$search}%")
            ->when(ctype_digit($digits), fn (Builder $query) => $query->orWhereLike('mobile', "%{$digits}%"))));
    }

    public function auditModule(): string
    {
        return 'beneficiaries';
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function auditMasked(): array
    {
        return ['nid_encrypted'];
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return ['nid_hash'];
    }
}
