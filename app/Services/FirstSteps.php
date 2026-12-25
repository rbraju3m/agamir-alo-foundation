<?php

namespace App\Services;

use App\Enums\Ability;
use App\Enums\CommitteeStatus;
use App\Enums\CommitteeType;
use App\Models\Committee;
use App\Models\FinancialAccount;
use App\Models\User;

/** What a new foundation has to do before everything works. Each step is shown to those who can do it. */
class FirstSteps
{
    public function __construct(private readonly Settings $settings, private readonly Fees $fees) {}

    /** @return list<array{name: string, href: string, is_done: bool}>|null Null when nothing is left to do. */
    public function for(User $user): ?array
    {
        $steps = [
            [Ability::SettingsManage, 'details', fn (): array => ['/settings', $this->hasDetails()]],
            [Ability::AccountsManage, 'accounts', fn (): array => ['/accounts', FinancialAccount::query()->exists()]],
            [Ability::SetupFinance, 'fees', fn (): array => ['/setup/fees', $this->fees->isSetUp()]],
            [Ability::CommitteesManage, 'committee', $this->committee(...)],
            [Ability::UsersManage, 'users', fn (): array => ['/users', User::query()->where('is_active', true)->count() > 1]],
        ];
        $shown = [];

        foreach ($steps as [$ability, $name, $find]) {
            if ($user->can($ability->value)) {
                [$href, $isDone] = $find();
                $shown[] = ['name' => $name, 'href' => $href, 'is_done' => $isDone];
            }
        }

        return in_array(false, array_column($shown, 'is_done'), true) ? $shown : null;
    }

    private function hasDetails(): bool
    {
        $details = $this->settings->get(Settings::ORGANIZATION);

        return $details['mobile'] !== null && ($details['address_bn'] ?? $details['address_en']) !== null;
    }

    /** @return array{string, bool} */
    private function committee(): array
    {
        $committees = Committee::query()->where('type', CommitteeType::Executive);
        $draft = (clone $committees)->where('status', CommitteeStatus::Draft)->latest('id')->first();

        return [$draft === null ? '/committees' : "/committees/{$draft->id}", $committees->where('status', CommitteeStatus::Active)->exists()];
    }
}
