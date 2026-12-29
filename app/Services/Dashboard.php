<?php

namespace App\Services;

use App\Enums\Ability;
use App\Enums\ActivityStatus;
use App\Enums\CommitteeStatus;
use App\Enums\CommitteeType;
use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TeamStatus;
use App\Enums\TransactionStatus;
use App\Models\Activity;
use App\Models\AdvisoryAssignment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\FinancialAccount;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\ReversalRequest;
use App\Models\Team;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** What the first page shows. Each part is null for someone who may not see it. */
class Dashboard
{
    public function __construct(private readonly Ledger $ledger, private readonly FirstSteps $steps) {}

    /** @return array<string, mixed> */
    public function for(User $user): array
    {
        $may = fn (Ability $ability): bool => $user->can($ability->value);

        return [
            'steps' => $this->steps->for($user),
            'members' => $may(Ability::MembersView) ? $this->members() : null,
            'committee' => $may(Ability::CommitteesView) ? $this->committee() : null,
            'advisors' => $may(Ability::AdvisorsView) ? AdvisoryAssignment::query()->open()->count() : null,
            'teams' => $may(Ability::TeamsView) ? $this->teams() : null,
            'accounts' => $may(Ability::AccountsView) ? $this->accounts() : null,
            'money' => $may(Ability::TransactionsView) ? $this->money() : null,
            'waiting' => $may(Ability::TransactionsView) ? [
                'expenses' => Transaction::query()->atStage('waiting')->count(),
                'reversals' => ReversalRequest::query()->waiting()->count(),
            ] : null,
            'fees' => $may(Ability::FeesView) ? [
                ...$this->fees(),
                // The chart leads to the payments behind it, for those who may see them.
                'category' => $may(Ability::TransactionsView) ? Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->value('id') : null,
            ] : null,
            'activities' => $may(Ability::ActivitiesView) ? $this->activities() : null,
            'reminders' => $may(Ability::MeetingsView) ? Meetings::reminders()->count() : null,
            'recent' => $may(Ability::TransactionsView)
                ? Transaction::query()->inLedger()->with(Transaction::NAMES)->latest('posted_at')->latest('id')->limit(6)->get()->map(fn (Transaction $entry): array => $entry->summary($may(Ability::BeneficiariesView))) : null,
            // Only what happened and to what, as the module itself would show it.
            'changes' => $this->changes($user),
        ];
    }

    /** @return array<string, mixed> */
    private function members(): array
    {
        $counts = Member::query()->toBase()->selectRaw('status, member_type_id, count(*) as total')->groupBy('status', 'member_type_id')->get();
        $active = $counts->where('status', MemberStatus::Active->value);

        return [
            'total' => (int) $counts->whereNotIn('status', [MemberStatus::Rejected->value, MemberStatus::Pending->value])->sum('total'),
            'active' => (int) $active->sum('total'),
            'inactive' => (int) $counts->where('status', MemberStatus::Inactive->value)->sum('total'),
            'suspended' => (int) $counts->where('status', MemberStatus::Suspended->value)->sum('total'),
            'pending' => (int) $counts->where('status', MemberStatus::Pending->value)->sum('total'),
            'types' => MemberType::query()->inOrder()->get()->map(fn (MemberType $type): array => ['id' => $type->id, ...$type->named(), 'count' => (int) $active->where('member_type_id', $type->id)->sum('total')])->values()->all(),
            'recent' => Member::query()->latest('id')->limit(5)->get()->map(fn (Member $member): array => [...$member->summary(), 'joined_on' => $member->joined_on->toDateString()])->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function committee(): ?array
    {
        $committee = Committee::query()->where('status', CommitteeStatus::Active)->where('type', CommitteeType::Executive)->latest('starts_on')->first();

        return $committee === null ? null : [
            'id' => $committee->id, 'name' => $committee->name_en ?? $committee->name_bn, 'name_bn' => $committee->name_bn, 'ends_on' => $committee->ends_on?->toDateString(),
            'people' => CommitteeMember::query()->open()->where('committee_id', $committee->id)->with('member', 'position')->get()
                ->sortBy(fn (CommitteeMember $place): array => [$place->position->sort_order, $place->id])->map(fn (CommitteeMember $place): array => [
                    'id' => $place->id, 'member' => $place->member->summary(), 'position' => ['name' => $place->position->name_en ?? $place->position->name_bn, 'name_bn' => $place->position->name_bn],
                ])->values()->all(),
        ];
    }

    /** @return array<string, int> */
    private function teams(): array
    {
        return [
            'total' => Team::query()->count(),
            'active' => Team::query()->where('status', TeamStatus::Active)->count(),
            'without_leader' => Team::query()->where('status', '!=', TeamStatus::Inactive)
                ->whereDoesntHave('places', fn ($places) => $places->open()->where('role', TeamRole::Leader)->whereRelation('member', 'status', MemberStatus::Active))->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function accounts(): array
    {
        $balances = $this->ledger->balances(Ledger::ACCOUNT);

        return [
            'total' => Money::fromPaisa(array_sum(array_map(Money::toPaisa(...), $balances))),
            'list' => FinancialAccount::query()->orderBy('id')->get()->filter(fn (FinancialAccount $account): bool => $account->is_active || Money::toPaisa($balances[$account->id] ?? '0') !== 0)
                ->map(fn (FinancialAccount $account): array => ['id' => $account->id, ...$account->named(), 'amount' => $balances[$account->id] ?? '0.00'])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function money(): array
    {
        $sums = "coalesce(sum(if(type = 'income', effect, 0)), 0) as income, coalesce(sum(if(type = 'expense', -effect, 0)), 0) as expense";
        $zero = ['income' => '0.00', 'expense' => '0.00'];
        $year = today()->startOfYear()->toDateString();
        $first = CarbonImmutable::today()->startOfMonth()->subMonths(11);
        $months = $this->entries()->where('transaction_date', '>=', $first->toDateString())->groupBy('part')->selectRaw("date_format(transaction_date, '%Y-%m-01') as part, {$sums}")->get()->keyBy('part');
        $years = $this->entries()->where('transaction_date', '>=', today()->startOfYear()->subYears(4)->toDateString())->groupBy('part')->selectRaw("cast(year(transaction_date) as char) as part, {$sums}")->orderBy('part')->get();
        $categories = $this->entries()->join('categories', 'categories.id', '=', 'transactions.category_id')->where('transaction_date', '>=', $year)->groupBy('transactions.type', 'categories.id', 'name_bn', 'name_en')
            ->selectRaw("transactions.type, categories.id, name_bn, coalesce(name_en, name_bn) as name, sum(if(transactions.type = 'income', effect, -effect)) as amount")->having('amount', '>', 0)->orderByDesc('amount')->get();
        $trend = [];

        for ($month = $first; $month->lte(today()); $month = $month->addMonth()) {
            $own = $months->get($month->toDateString());
            $trend[] = ['part' => $month->toDateString(), 'income' => $own->income ?? '0.00', 'expense' => $own->expense ?? '0.00'];
        }

        return [
            'all' => (array) ($this->entries()->selectRaw($sums)->first() ?? $zero),
            'month' => ['income' => $trend[11]['income'], 'expense' => $trend[11]['expense']],
            'months' => $trend,
            'years' => $years,
            'income_by' => $categories->where('type', 'income')->values(),
            'expense_by' => $categories->where('type', 'expense')->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function fees(): array
    {
        $first = CarbonImmutable::today()->startOfMonth()->subMonths(11);
        $paid = $this->entries()->join('categories', 'categories.id', '=', 'transactions.category_id')->where('system_key', 'membership_fee')->where('transaction_date', '>=', $first->toDateString())
            ->groupBy('part')->selectRaw("date_format(transaction_date, '%Y-%m-01') as part, sum(effect) as amount")->pluck('amount', 'part');
        $months = [];

        for ($month = $first; $month->lte(today()); $month = $month->addMonth()) {
            $months[] = ['part' => $month->toDateString(), 'amount' => (string) ($paid[$month->toDateString()] ?? '0.00')];
        }

        return [
            ...(array) Fees::owed()->selectRaw('coalesce(sum(unpaid), 0) as owed, count(distinct member_id) as members')->first(),
            'month' => $months[11]['amount'],
            'months' => $months,
        ];
    }

    /** @return array<string, mixed> */
    private function activities(): array
    {
        return [
            'ongoing' => Activity::query()->where('status', ActivityStatus::Ongoing)->count(),
            'planned' => Activity::query()->where('status', ActivityStatus::Planned)->count(),
            'recent' => Activity::query()->latest('starts_on')->latest('id')->limit(5)->get()->map(fn (Activity $activity): array => [
                'id' => $activity->id, 'name' => $activity->name, 'starts_on' => $activity->starts_on->toDateString(), 'status' => $activity->status->value,
            ])->all(),
        ];
    }

    /** @return list<array<string, mixed>>|null */
    private function changes(User $user): ?array
    {
        $modules = array_keys(array_filter(['committees' => Ability::CommitteesView, 'advisors' => Ability::AdvisorsView, 'teams' => Ability::TeamsView], fn (Ability $ability): bool => $user->can($ability->value)));

        return $modules === [] ? null : array_values(AuditLog::query()->whereIn('module', $modules)->latest('id')->limit(6)->get()->map(fn (AuditLog $log): array => [
            'id' => $log->id, 'module' => $log->module, 'event' => $log->event, 'label' => $log->subject_label, 'at' => $log->created_at->toIso8601String(),
        ])->all());
    }

    private function entries(): Builder
    {
        return DB::table('transactions')->whereIn('transactions.status', array_column(TransactionStatus::inLedger(), 'value'))->whereIn('transactions.type', ['income', 'expense']);
    }
}
