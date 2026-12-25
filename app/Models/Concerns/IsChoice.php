<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** An item of a list that people set up: two names, an order, and active or not. */
trait IsChoice
{
    use LogsChanges, TracksUsers;

    /** @param  Builder<static>  $query */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** @return array{name: string, name_bn: string} */
    public function named(): array
    {
        return ['name' => $this->name_en ?? $this->name_bn, 'name_bn' => $this->name_bn];
    }

    public function auditModule(): string
    {
        return 'finance_setup';
    }

    public function auditLabel(): string
    {
        return $this->name_bn;
    }
}
