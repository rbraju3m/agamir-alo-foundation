<?php

namespace App\Models;

use App\Enums\Ability;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Concerns\TracksUsers;
use App\Support\Digits;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * One entry of the ledger. Add and change entries only through App\Services\Transactions.
 *
 * @property string $effect What it does to its account, calculated by the database
 * @property int|null $created_by
 * @property CarbonInterface $created_at
 */
class Transaction extends Model
{
    use TracksUsers;

    /** What summary() needs. */
    public const NAMES = ['account', 'category', 'fund', 'method', 'member', 'beneficiary', 'activity'];

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'status' => TransactionStatus::class,
            'transaction_date' => 'immutable_date',
            'amount' => 'decimal:2',
            'effect' => 'decimal:2',
            'is_reversal' => 'boolean',
            'is_historical' => 'boolean',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /** The last guard for rule F2, if some code forgets to use the service. */
    protected static function booted(): void
    {
        static::updating(function (self $entry): void {
            $was = $entry->getRawOriginal('status');
            $onlyReversed = array_diff(array_keys($entry->getDirty()), ['status', 'updated_at', 'updated_by']) === [] && $entry->status === TransactionStatus::Reversed;

            if ($was !== TransactionStatus::Draft->value && ! ($was === TransactionStatus::Posted->value && $onlyReversed)) {
                throw new LogicException('A posted or cancelled entry cannot be changed.');
            }
        });
        static::deleting(fn () => throw new LogicException('An entry cannot be deleted.'));
    }

    /** @return BelongsTo<FinancialAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class, 'financial_account_id');
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<Beneficiary, $this> */
    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    /** @return BelongsTo<Activity, $this> */
    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<self, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    /** @return HasOne<self, $this> */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    /** @return HasMany<ReversalRequest, $this> */
    public function reversalRequests(): HasMany
    {
        return $this->hasMany(ReversalRequest::class);
    }

    /** @return HasMany<TransactionAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(TransactionAttachment::class);
    }

    /** @return HasMany<FeeAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(FeeAllocation::class);
    }

    /** The other side of a transfer. */
    public function twin(): self
    {
        return self::query()->where('transfer_group', $this->transfer_group)->whereKeyNot($this->id)->sole();
    }

    /** The status, with the steps of approval told apart. */
    public function stage(): string
    {
        return match (true) {
            $this->status !== TransactionStatus::Draft => $this->status->value,
            $this->approved_at !== null => 'approved',
            $this->submitted_at !== null => 'waiting',
            default => 'draft',
        };
    }

    /** @param  Builder<static>  $query */
    public function scopeInLedger(Builder $query): void
    {
        $query->whereIn('status', TransactionStatus::inLedger());
    }

    /**
     * Monthly membership fees.
     *
     * @param  Builder<static>  $query
     */
    public function scopeFees(Builder $query): void
    {
        $query->whereIn('category_id', Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->select('id'));
    }

    /** @param  Builder<static>  $query */
    public function scopeAtStage(Builder $query, string $stage): void
    {
        match ($stage) {
            'draft' => $query->where('status', 'draft')->whereNull('submitted_at'),
            'waiting' => $query->where('status', 'draft')->whereNotNull('submitted_at')->whereNull('approved_at'),
            'approved' => $query->where('status', 'draft')->whereNotNull('approved_at'),
            'reversal_waiting' => $query->whereHas('reversalRequests', fn (Builder $request) => $request->where('status', 'waiting')),
            default => $query->where('status', $stage),
        };
    }

    /** @param  Builder<static>  $query */
    public function scopeSearch(Builder $query, ?string $search, bool $withBeneficiaries): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $number = preg_match('/^(?:(?:TRX|RCP|VCH)-?)?0*(\d{1,9})$/i', Digits::toLatin($search), $found) === 1 ? (int) $found[1] : null;
        $query->where(fn (Builder $query) => $query
            ->whereLike('party_name', "%{$search}%")
            ->orWhereLike('reference_no', "%{$search}%")
            ->orWhereLike('description', "%{$search}%")
            ->orWhereHas('member', fn (Builder $member) => $member->whereLike('name_bn', "%{$search}%")->orWhereLike('name_en', "%{$search}%"))
            ->when($withBeneficiaries, fn (Builder $query) => $query->orWhereHas('beneficiary', fn (Builder $person) => $person->whereLike('name', "%{$search}%")))
            ->when($number !== null, fn (Builder $query) => $query->orWhere('number', $number)->orWhere('document_no', $number)));
    }

    /**
     * The months a fee payment covers or covered. Load `allocations.due` first.
     *
     * @return list<array{month: string, amount: string, is_part: bool}>
     */
    public function feeMonths(): array
    {
        return array_values($this->allocations->sortBy(fn (FeeAllocation $part) => $part->due->month)->map(fn (FeeAllocation $part): array => [
            'month' => $part->due->month->toDateString(), 'amount' => $part->amount, 'is_part' => $part->amount !== $part->due->amount,
        ])->all());
    }

    public function code(): string
    {
        return sprintf('TRX-%06d', $this->number);
    }

    /** The number on the receipt or voucher. */
    public function documentCode(): ?string
    {
        return $this->document_no === null ? null : sprintf('%s-%06d', $this->type === TransactionType::Income ? 'RCP' : 'VCH', $this->document_no);
    }

    /**
     * Who paid or received. A person who received help is named only to those who may know.
     *
     * @return array{kind: string, id: int|null, name: string|null, name_bn: string|null}|null
     */
    public function party(bool $seesBeneficiaries): ?array
    {
        return match (true) {
            $this->member !== null => ['kind' => 'member', 'id' => $this->member->id, 'name' => $this->member->name_en ?? $this->member->name_bn, 'name_bn' => $this->member->name_bn],
            $this->beneficiary_id !== null && ! $seesBeneficiaries => ['kind' => 'hidden', 'id' => null, 'name' => null, 'name_bn' => null],
            $this->beneficiary !== null => ['kind' => 'beneficiary', 'id' => $this->beneficiary->id, 'name' => $this->beneficiary->name, 'name_bn' => null],
            $this->party_name !== null => ['kind' => 'other', 'id' => null, 'name' => $this->party_name, 'name_bn' => null],
            default => null,
        };
    }

    /** The number to send a receipt to, for someone who may see the details of members (rule F30). */
    public function payerMobile(User $viewer): ?string
    {
        return $this->type === TransactionType::Income && $viewer->can(Ability::MembersView->value) ? $this->member?->mobile : null;
    }

    /**
     * What lists and pages show. Load self::NAMES first.
     *
     * @return array<string, mixed>
     */
    public function summary(bool $seesBeneficiaries): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code(),
            'document' => $this->documentCode(),
            'type' => $this->type->value,
            'stage' => $this->stage(),
            'is_reversal' => $this->is_reversal,
            'date' => $this->transaction_date->toDateString(),
            'amount' => $this->amount,
            'effect' => $this->effect,
            'account' => $this->account->named(),
            'category' => $this->category?->named(),
            'fund' => $this->fund->named(),
            'method' => $this->method?->named(),
            'activity' => $this->activity?->only(['id', 'name']),
            'party' => $this->party($seesBeneficiaries),
            'reference_no' => $this->reference_no,
            'description' => $this->description,
        ];
    }
}
