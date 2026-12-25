<?php

namespace App\Models;

use App\Enums\ActivityStatus;
use App\Enums\TransactionStatus;
use App\Models\Concerns\TracksUsers;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something the foundation does, such as giving out food. Change it only through App\Services\Activities, which also logs. */
class Activity extends Model
{
    use TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'estimated_budget' => 'decimal:2', 'status' => ActivityStatus::class,
        ];
    }

    /** @return BelongsTo<ActivityType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ActivityType::class, 'activity_type_id');
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'activity_teams')->withPivot('is_responsible');
    }

    /** @return HasMany<ActivityMember, $this> */
    public function places(): HasMany
    {
        return $this->hasMany(ActivityMember::class);
    }

    /** @return HasMany<ActivityAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(ActivityAttachment::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Adds `spent`: what its posted expenses cost, without those that were reversed (rule V2).
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithSpent(Builder $query): void
    {
        $query->addSelect(['spent' => Transaction::query()->whereColumn('activity_id', 'activities.id')
            ->whereIn('status', TransactionStatus::inLedger())->selectRaw('coalesce(-sum(effect), 0)')]);
    }

    /** Load with withSpent() first. */
    public function spent(): string
    {
        return Money::fromPaisa(Money::toPaisa((string) $this->getAttribute('spent')));
    }

    public function isOverBudget(): bool
    {
        return $this->estimated_budget !== null && Money::toPaisa($this->spent()) > Money::toPaisa($this->estimated_budget);
    }

    public function code(): string
    {
        return sprintf('ACT-%04d', $this->id);
    }

    public function auditLabel(): string
    {
        return "{$this->code()} – {$this->name}";
    }
}
