<?php

namespace App\Enums;

/** Rules M1 to M8 in docs/03-business-rules.md. */
enum MemberStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';
    case Resigned = 'resigned';
    case Rejected = 'rejected';
    case Deceased = 'deceased';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Pending => [self::Active, self::Rejected],
            self::Active => [self::Inactive, self::Suspended, self::Resigned, self::Deceased],
            self::Inactive => [self::Active, self::Resigned, self::Deceased],
            self::Suspended => [self::Active, self::Inactive, self::Resigned, self::Deceased],
            self::Resigned => [self::Active],
            self::Rejected => [self::Pending],
            self::Deceased => [],
        };
    }

    public function needsReason(): bool
    {
        return in_array($this, [self::Suspended, self::Resigned, self::Rejected], true);
    }

    /** Someone who left holds nothing any more. */
    public function endsResponsibilities(): bool
    {
        return in_array($this, [self::Resigned, self::Deceased], true);
    }

    /** Was this person ever accepted as a member? */
    public function wasAccepted(): bool
    {
        return ! in_array($this, [self::Pending, self::Rejected], true);
    }
}
