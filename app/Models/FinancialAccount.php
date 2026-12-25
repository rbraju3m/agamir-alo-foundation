<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Models\Concerns\LogsChanges;
use App\Models\Concerns\TracksUsers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Where money is kept: cash, a bank account or a mobile wallet. App\Services\Ledger calculates its balance. */
class FinancialAccount extends Model
{
    use LogsChanges, TracksUsers;

    protected $guarded = [];

    protected $hidden = ['identifier_encrypted'];

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['type' => AccountType::class, 'opened_on' => 'immutable_date', 'is_active' => 'boolean', 'identifier_encrypted' => 'encrypted'];
    }

    /** @return HasMany<AccountOpening, $this> */
    public function openings(): HasMany
    {
        return $this->hasMany(AccountOpening::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return HasMany<AccountReconciliation, $this> */
    public function reconciliations(): HasMany
    {
        return $this->hasMany(AccountReconciliation::class);
    }

    /** @return array{name: string, name_bn: string} */
    public function named(): array
    {
        return ['name' => $this->name_en ?? $this->name_bn, 'name_bn' => $this->name_bn];
    }

    /** Enough to recognise the account number, not to use it. */
    public function maskedIdentifier(): ?string
    {
        $number = $this->identifier_encrypted;

        return $number === null ? null : '•••• '.(mb_strlen($number) > 6 ? mb_substr($number, -4) : '');
    }

    public function auditModule(): string
    {
        return 'accounts';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }

    /** @return list<string> */
    public function auditMasked(): array
    {
        return ['identifier_encrypted'];
    }
}
