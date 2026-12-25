<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/** A dated place that someone holds: open until it gets an end date. */
trait HasPeriod
{
    /** @param  Builder<static>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('ended_on');
    }

    public function isOpen(): bool
    {
        return $this->ended_on === null;
    }

    /** End it on this day, or on the day it started when that is later. */
    public function end(string $on, ?string $reason): void
    {
        $this->update(['ended_on' => max($on, $this->started_on->toDateString()), 'end_reason' => $reason]);
    }
}
