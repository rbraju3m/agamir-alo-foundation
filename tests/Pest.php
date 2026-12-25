<?php

use App\Enums\BuiltInRole;
use App\Enums\TransactionType;
use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Ledger;
use App\Services\Settings;
use App\Services\Transactions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->beforeEach(function () {
    $this->withoutVite();
    // Every part is on, as their tests need them. A new installation starts with them off (PartsTest).
    Setting::query()->create(['key' => Settings::PARTS, 'value' => ['activities' => true, 'meetings' => true]]);
})->in('Feature');

/** @param  array<string, mixed>  $details */
function superAdmin(array $details = []): User
{
    return User::factory()->create($details)->assignRole(BuiltInRole::SuperAdmin->value);
}

/** A user whose only role has exactly these abilities. */
function userWith(string ...$abilities): User
{
    $role = Role::create(['name' => 'Test role '.Role::count(), 'name_bn' => 'পরীক্ষা', 'guard_name' => 'web']);
    $role->syncPermissions($abilities);

    return User::factory()->create()->assignRole($role);
}

function roleId(BuiltInRole $role): int
{
    return Role::query()->where('name', $role->value)->sole()->id;
}

/** An account that holds this much of the general fund, and so much Zakat, from the start of 2026. */
function account(string $general = '0', string $zakat = '0', array $details = []): FinancialAccount
{
    $account = FinancialAccount::create(['name_bn' => 'হিসাব '.FinancialAccount::count(), 'type' => 'cash', 'opened_on' => '2026-01-01', ...$details]);

    foreach ([[fundId(), $general], [fundId(false), $zakat]] as [$fund, $amount]) {
        if ((float) $amount > 0) {
            $account->openings()->create(['fund_id' => $fund, 'amount' => $amount]);
        }
    }

    return $account;
}

function fundId(bool $general = true): int
{
    return Fund::query()->where('is_restricted', ! $general)->orderBy('id')->firstOrFail()->id;
}

/** What the form for income or an expense sends. */
function entryForm(string $type, FinancialAccount $account, string $amount = '500', array $changes = []): array
{
    return [
        'transaction_date' => today()->toDateString(), 'amount' => $amount, 'financial_account_id' => $account->id,
        'category_id' => Category::query()->where('type', $type)->whereNull('system_key')->firstOrFail()->id,
        'payment_method_id' => PaymentMethod::query()->firstOrFail()->id, 'fund_id' => fundId(),
        'request_key' => (string) Str::uuid(), ...$changes,
    ];
}

/** A saved draft, made directly by the service. */
function draftOf(string $type, ?FinancialAccount $account = null, string $amount = '500', ?User $by = null, array $changes = []): Transaction
{
    $form = entryForm($type, $account ?? account('1000'), $amount, $changes);
    $by ??= User::factory()->create();
    $before = Auth::user();
    Auth::login($by);
    $entry = app(Transactions::class)->draft(TransactionType::from($type), Arr::except($form, 'request_key'), $form['request_key'], $by);
    $before === null ? Auth::logout() : Auth::login($before);

    return $entry;
}

/** A posted entry. An expense is approved by someone else on the way. */
function postedEntry(string $type, FinancialAccount $account, string $amount = '500', array $changes = []): Transaction
{
    $service = app(Transactions::class);
    $entry = draftOf($type, $account, $amount, changes: $changes);
    $by = $entry->creator()->firstOrFail();

    if ($type === 'expense') {
        $service->submit($entry, $by);
        $service->approve($entry, User::factory()->create());
    }

    $service->post($entry, $by);

    return $entry->refresh();
}

function balanceOf(FinancialAccount $account): string
{
    return app(Ledger::class)->balance($account->id);
}

/** An activity that is going on. The same name gives the same activity. */
function activity(array $details = []): Activity
{
    return Activity::query()->firstOrCreate(['name' => $details['name'] ?? 'শীতবস্ত্র বিতরণ'], [
        'activity_type_id' => ActivityType::query()->firstOrFail()->id, 'starts_on' => '2026-01-10', 'status' => 'ongoing', ...$details,
    ]);
}
