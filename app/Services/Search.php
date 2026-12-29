<?php

namespace App\Services;

use App\Enums\Ability;
use App\Models\Activity;
use App\Models\Committee;
use App\Models\FinancialAccount;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Digits;

/**
 * Finds records from anywhere, for the search at the top of each page. Each kind is looked for only when the user may
 * open it, so the answer never tells that something hidden exists. A part that is off is refused by the gate.
 */
class Search
{
    /** So many of each kind. Whoever needs more has the lists. */
    private const MOST = 5;

    /** @return array<string, list<array<string, mixed>>> */
    public function find(string $words, User $user): array
    {
        $words = trim($words);

        // One letter fits almost everything, but one digit can be the number of a member.
        if (mb_strlen($words) < 2 && ! ctype_digit(Digits::toLatin($words))) {
            return [];
        }

        $sees = $user->can(Ability::BeneficiariesView->value);
        $kinds = [
            'members' => [Ability::MembersView, fn () => Member::query()->search($words)->orderBy('name_bn')->orderBy('id')->limit(self::MOST)->get()->map(fn (Member $member): array => $member->summary())],
            'entries' => [Ability::TransactionsView, fn () => Transaction::query()->search($words, $sees)->with(Transaction::NAMES)->latest('transaction_date')->latest('id')->limit(self::MOST)->get()->map(fn (Transaction $entry): array => $entry->summary($sees))],
            'committees' => [Ability::CommitteesView, fn () => Committee::query()->whereAny(['name_bn', 'name_en'], 'like', "%{$words}%")->latest('starts_on')->limit(self::MOST)->get()->map(fn (Committee $committee): array => ['id' => $committee->id, ...$this->named($committee)])],
            'teams' => [Ability::TeamsView, fn () => Team::query()->whereAny(['name_bn', 'name_en'], 'like', "%{$words}%")->orderBy('name_bn')->limit(self::MOST)->get()->map(fn (Team $team): array => ['id' => $team->id, ...$this->named($team)])],
            'accounts' => [Ability::AccountsView, fn () => FinancialAccount::query()->whereAny(['name_bn', 'name_en'], 'like', "%{$words}%")->orderBy('id')->limit(self::MOST)->get()->map(fn (FinancialAccount $account): array => ['id' => $account->id, ...$this->named($account)])],
            'activities' => [Ability::ActivitiesView, fn () => Activity::query()->whereLike('name', "%{$words}%")->latest('starts_on')->limit(self::MOST)->get()->map(fn (Activity $activity): array => ['id' => $activity->id, 'name' => $activity->name, 'name_bn' => $activity->name])],
            'meetings' => [Ability::MeetingsView, fn () => Meeting::query()->whereLike('title', "%{$words}%")->latest('held_on')->limit(self::MOST)->get()->map(fn (Meeting $meeting): array => ['id' => $meeting->id, 'name' => $meeting->title, 'name_bn' => $meeting->title])],
        ];
        $found = [];

        foreach ($kinds as $kind => [$ability, $look]) {
            if ($user->can($ability->value)) {
                $found[$kind] = array_values($look()->all());
            }
        }

        return $found;
    }

    /** @return array{name: string, name_bn: string} */
    private function named(Committee|Team|FinancialAccount $record): array
    {
        return ['name' => $record->name_en ?? $record->name_bn, 'name_bn' => $record->name_bn];
    }
}
