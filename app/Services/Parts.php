<?php

namespace App\Services;

use App\Enums\Ability;

/**
 * Parts of the system that the foundation can switch off when it does not need them.
 *
 * While a part is off, the gate refuses its abilities to everyone, Super Admins included, which closes its addresses
 * and hides it everywhere. Its records and the permissions of the roles stay as they are.
 */
class Parts
{
    public const ACTIVITIES = 'activities';

    public const MEETINGS = 'meetings';

    private const ABILITIES = [
        self::ACTIVITIES => [Ability::ActivitiesView, Ability::ActivitiesManage, Ability::ReportsActivities],
        self::MEETINGS => [Ability::MeetingsView, Ability::MeetingsManage],
    ];

    public function __construct(private readonly Settings $settings) {}

    /** @return array<string, bool> */
    public function all(): array
    {
        return array_map(boolval(...), $this->settings->get(Settings::PARTS));
    }

    public function isOn(string $part): bool
    {
        return $this->all()[$part];
    }

    /** Whether an ability belongs to a part that is off. */
    public function hides(string $ability): bool
    {
        foreach (self::ABILITIES as $part => $abilities) {
            if (in_array($ability, array_column($abilities, 'value'), true)) {
                return ! $this->isOn($part);
            }
        }

        return false;
    }

    /** @return list<string> */
    public function hidden(): array
    {
        return array_values(array_filter(Ability::names(), $this->hides(...)));
    }
}
