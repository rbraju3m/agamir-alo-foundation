<?php

namespace App\Support;

/** Two dates as Y-m-d text. An empty end means it still goes on. */
class Period
{
    /** Ending and starting on the same day is a handover, not an overlap. */
    public static function overlap(string $start, ?string $end, string $otherStart, ?string $otherEnd): bool
    {
        return $start === $otherStart || (($otherEnd === null || $start < $otherEnd) && ($end === null || $otherStart < $end));
    }
}
