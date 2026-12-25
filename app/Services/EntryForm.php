<?php

namespace App\Services;

use App\Enums\Ability;
use App\Models\Activity;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Models\Transaction;
use App\Models\User;

/** What the pop-up for writing income or an expense offers. Whether a choice is allowed is decided by Transactions. */
class EntryForm
{
    /** @return array<string, mixed>|null Null for someone who writes neither */
    public static function choices(User $user): ?array
    {
        if (! $user->canAny([Ability::IncomeCreate->value, Ability::ExpensesCreate->value])) {
            return null;
        }

        $activities = $user->can(Ability::ExpensesCreate->value) && $user->can(Ability::ActivitiesView->value)
            ? Activity::query()->select('activities.*')->withSpent()->latest('starts_on')->latest('id')->get() : null;

        return [
            'categories' => Category::query()->where('is_active', true)->whereNull('system_key')->inOrder()->get()->map(fn (Category $category): array => ['id' => $category->id, 'type' => $category->type->value, ...$category->named()]),
            'accounts' => FinancialAccount::query()->where('is_active', true)->orderBy('id')->get()->map(fn (FinancialAccount $account): array => ['id' => $account->id, ...$account->named()]),
            'methods' => PaymentMethod::query()->where('is_active', true)->inOrder()->get()->map(fn (PaymentMethod $method): array => ['id' => $method->id, ...$method->named()]),
            'funds' => Fund::query()->where('is_active', true)->inOrder()->get()->map(fn (Fund $fund): array => ['id' => $fund->id, ...$fund->named()]),
            'activities' => $activities?->map(fn (Activity $activity): array => [
                'id' => $activity->id, 'name' => $activity->name, 'starts_on' => $activity->starts_on->toDateString(), 'budget' => $activity->estimated_budget, 'spent' => $activity->spent(),
            ]),
        ];
    }

    /**
     * What a draft holds now. Load Transaction::NAMES first.
     *
     * @return array<string, mixed>
     */
    public static function draft(Transaction $entry, User $user): array
    {
        return [
            ...$entry->only(['id', 'amount', 'category_id', 'financial_account_id', 'payment_method_id', 'fund_id', 'activity_id', 'member_id', 'party_name', 'reference_no', 'description']),
            'code' => $entry->code(),
            'transaction_date' => $entry->transaction_date->toDateString(),
            'member' => $entry->member?->summary(),
            'was_approved' => $entry->submitted_at !== null,
            ...($user->can(Ability::BeneficiariesView->value) ? [
                'beneficiary_id' => $entry->beneficiary_id,
                'beneficiary' => $entry->beneficiary?->only(['id', 'name', 'mobile']),
            ] : ['beneficiary_id' => null, 'beneficiary' => null]),
        ];
    }
}
