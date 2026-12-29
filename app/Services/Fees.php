<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\FeeExemption;
use App\Models\FeeRate;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\MemberType;
use App\Models\Transaction;
use App\Models\User;
use App\Support\Digits;
use App\Support\Money;
use App\Support\Refuse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as Query;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection as Items;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Monthly membership fees (rules S1 to S24). A month is always its first day, such as "2026-01-01".
 * Every change runs inside Ledger::change(), so a month is never charged or paid twice.
 */
class Fees
{
    public function __construct(
        private readonly Ledger $ledger,
        private readonly Settings $settings,
        private readonly Transactions $transactions,
    ) {}

    public static function thisMonth(): string
    {
        return today()->startOfMonth()->toDateString();
    }

    /**
     * Every month that is charged, with what is `paid` and still `unpaid`. A month that was paid in advance
     * stops being charged when that payment is reversed, until the month comes.
     */
    public static function dues(): Builder
    {
        $money = DB::table('fee_allocations')->whereNull('released_at')->groupBy('membership_due_id')->selectRaw('membership_due_id, sum(amount) as paid');

        return DB::query()->fromSub(
            DB::table('membership_dues')->leftJoinSub($money, 'money', 'money.membership_due_id', '=', 'membership_dues.id')
                ->where(fn (Builder $query) => $query->where('source', '<>', MembershipDue::ADVANCE)->orWhereNotNull('money.paid')->orWhereNotNull('waived_at'))
                ->select('membership_dues.*')
                ->selectRaw('coalesce(money.paid, 0.00) as paid, membership_dues.amount - membership_dues.waived_amount - coalesce(money.paid, 0.00) as unpaid'),
            'dues',
        );
    }

    /** What members owe today: unpaid months up to this one. */
    public static function owed(): Builder
    {
        return self::dues()->where('month', '<=', self::thisMonth())->where('unpaid', '>', 0);
    }

    /**
     * The charged months of a member with the state of each, the newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function monthsOf(Member $member, ?int $last = null): array
    {
        return array_values(self::dues()->where('member_id', $member->id)->orderByDesc('month')->when($last !== null, fn (Builder $query) => $query->limit((int) $last))->get()->map(fn (object $due): array => [
            'id' => $due->id,
            'month' => $due->month,
            'amount' => $due->amount,
            'paid' => $due->paid,
            'unpaid' => $due->unpaid,
            'waive_reason' => $due->waive_reason,
            'state' => match (true) {
                Money::toPaisa($due->unpaid) === 0 => $due->waived_at === null ? 'paid' : 'waived',
                $due->unpaid !== $due->amount => 'partial',
                default => 'unpaid',
            },
        ])->all());
    }

    /** Nothing is charged before the first month is chosen and a rate exists. */
    public function isSetUp(): bool
    {
        return $this->settings->get(Settings::FEES)['start_month'] !== null && FeeRate::query()->where('is_applicable', true)->exists();
    }

    /**
     * Months up to now that a member owes but that were not charged yet (rules S1 and S2).
     *
     * @return list<array{member_id: int, month: string, rate: FeeRate}>
     */
    public function missing(?int $memberId = null): array
    {
        $start = $this->settings->fresh(Settings::FEES)['start_month'];
        $rates = $this->rates();
        $missing = [];

        if ($start === null || $rates->isEmpty()) {
            return [];
        }

        // A month that was chosen for a member may lie before the one for everyone (rule S22).
        $own = Member::query()->when($memberId !== null, fn (Query $query) => $query->whereKey($memberId))->min('fee_from');
        $months = self::months(max($own === null ? $start : min($start, substr((string) $own, 0, 10)), (string) $this->earliest()), self::thisMonth());

        $this->withHistory()->whereNotIn('status', [MemberStatus::Pending, MemberStatus::Rejected])->when($memberId !== null, fn (Query $query) => $query->whereKey($memberId))
            ->chunkById(300, function (Collection $members) use ($start, $months, $rates, &$missing): void {
                $charged = self::dues()->whereIn('member_id', $members->modelKeys())->get(['member_id', 'month'])->groupBy('member_id')->map(fn (Items $dues) => $dues->pluck('month')->flip());

                foreach ($members as $member) {
                    foreach ($months as $month) {
                        $rate = isset($charged[$member->id][$month]) || ($member->fee_from === null && $month < $start) ? null : $this->rateFor($member, $month, $rates);

                        if ($rate !== null) {
                            $missing[] = ['member_id' => $member->id, 'month' => $month, 'rate' => $rate];
                        }
                    }
                }
            });

        return $missing;
    }

    /** Charge every month that is missing. Running it again does nothing (rule S2). */
    public function createDues(?Member $member = null): int
    {
        return $this->ledger->change(function () use ($member): int {
            $missing = $this->missing($member?->id);

            foreach (array_chunk($missing, 500) as $part) {
                // A month that was paid in advance and then reversed has a row already. It gets the rate that counts now.
                DB::table('membership_dues')->upsert(array_map(fn (array $due): array => [
                    'member_id' => $due['member_id'], 'month' => $due['month'], 'amount' => $due['rate']->amount, 'fee_rate_id' => $due['rate']->id,
                    'source' => MembershipDue::SYSTEM, 'created_at' => now(), 'updated_at' => now(),
                ], $part), ['member_id', 'month'], ['amount', 'fee_rate_id', 'source', 'updated_at']);
            }

            if ($missing !== []) {
                Audit::write('dues_created', 'fees', $member, $member?->auditLabel(), null, [
                    'months' => count($missing), 'amount' => Money::fromPaisa(array_sum(array_map(fn (array $due): int => Money::toPaisa($due['rate']->amount), $missing))),
                ]);
            }

            return count($missing);
        });
    }

    /**
     * Take the payments of one or more members, with one receipt for each (rule S11). All are saved, or none.
     * What someone gives on top of the fee can be a donation, with a receipt of its own (rule S23).
     * The key belongs to one form, so sending it twice saves it once.
     *
     * @param  list<array{member_id: int, amount: string, reference_no: string|null, donation?: string|null, donation_category_id?: int|null}>  $payments
     * @param  array{transaction_date: string, financial_account_id: int, payment_method_id: int}  $details
     */
    public function collect(array $payments, array $details, string $key, User $by): void
    {
        $this->ledger->change(function () use ($payments, $details, $key, $by): void {
            if ($this->savedBefore($payments, $details, $key, $by)) {
                return;
            }

            foreach ($payments as $index => $payment) {
                $member = $this->withHistory()->lockForUpdate()->findOrFail($payment['member_id']);
                $this->createDues($member);
                $parts = $this->divide($member, Money::toPaisa($payment['amount']), "payments.{$index}.amount");
                $entry = $this->transactions->takeFee(
                    [...$details, 'member_id' => $member->id, 'amount' => $payment['amount'], 'reference_no' => $payment['reference_no'], 'collection_batch' => $key],
                    Uuid::uuid5($key, (string) $member->id)->toString(), $by,
                );

                foreach ($parts as $part) {
                    // An advance month keeps the rate that was known when it was paid (rule S15).
                    $dueId = $part['due_id'] ?? MembershipDue::query()->updateOrCreate(
                        ['member_id' => $member->id, 'month' => $part['month']],
                        ['amount' => $part['rate']?->amount, 'fee_rate_id' => $part['rate']?->id, 'source' => MembershipDue::ADVANCE],
                    )->id;
                    $entry->allocations()->create(['membership_due_id' => $dueId, 'amount' => Money::fromPaisa($part['paisa'])]);
                }

                if (isset($payment['donation'], $payment['donation_category_id'])) {
                    $this->transactions->takeDonation(
                        [...$details, 'member_id' => $member->id, 'amount' => $payment['donation'], 'category_id' => $payment['donation_category_id'], 'reference_no' => $payment['reference_no'], 'collection_batch' => $key],
                        Uuid::uuid5($key, "{$member->id}-donation")->toString(), $by,
                    );
                }
            }
        });
    }

    /**
     * A fee from the old books. It pays the month that the book names, not the oldest one (rule I9).
     *
     * @param  array<string, mixed>  $details
     */
    public function recordOld(int $memberId, string $month, array $details, string $key, User $by): Transaction
    {
        return $this->ledger->change(function () use ($memberId, $month, $details, $key, $by): Transaction {
            $member = $this->withHistory()->lockForUpdate()->findOrFail($memberId);
            $feeId = Category::query()->where('system_key', Category::MEMBERSHIP_FEE)->sole()->id;
            $entry = $this->transactions->recordOld(TransactionType::Income, [...$details, 'member_id' => $memberId, 'category_id' => $feeId], $key, $by, isFee: true);

            // The same key was saved before, with its month.
            if ($entry->allocations()->exists()) {
                return $entry;
            }

            $this->createDues($member);
            $due = self::dues()->where('member_id', $memberId)->where('month', $month)->first(['id', 'unpaid']);
            $unpaid = $due === null ? 0 : Money::toPaisa($due->unpaid);
            Refuse::when($due === null || Money::toPaisa($entry->amount) > $unpaid, 'amount', __('At most :amount can be paid now, up to :month.', ['amount' => Money::show($unpaid), 'month' => self::monthName($month)]));
            $entry->allocations()->create(['membership_due_id' => $due->id, 'amount' => $entry->amount]);

            return $entry;
        });
    }

    /**
     * The first month each member pays for, or null for the month after they joined. Months before it are taken back,
     * and months that are now owed are charged at once (rule S22). All are saved, or none.
     *
     * @param  list<array{member_id: int, fee_from: string|null}>  $starts
     * @return int How many months were charged
     */
    public function startFrom(array $starts): int
    {
        return $this->ledger->change(function () use ($starts): int {
            foreach ($starts as $index => $start) {
                $this->move(Member::query()->lockForUpdate()->findOrFail($start['member_id']), $start['fee_from'], "members.{$index}.fee_from");
            }

            return $this->createDues(count($starts) === 1 ? Member::query()->findOrFail($starts[0]['member_id']) : null);
        });
    }

    private function move(Member $member, ?string $from, string $field): void
    {
        $member->update(['fee_from' => $from]);
        $this->takeBack(MembershipDue::query()->where('member_id', $member->id)->where('source', MembershipDue::SYSTEM)->where('month', '<', self::firstMonth($member)), $field);
    }

    /** The first month this member pays for, before the first month for everyone and the rates are looked at. */
    public static function firstMonth(Member $member): string
    {
        return $member->fee_from?->toDateString() ?? self::monthAfterJoining($member);
    }

    public static function monthAfterJoining(Member $member): string
    {
        return $member->joined_on->startOfMonth()->addMonth()->toDateString();
    }

    /** Nothing can be charged before the first rate, whatever is chosen for a member. */
    public function earliest(): ?string
    {
        $rate = FeeRate::query()->where('is_applicable', true)->min('effective_from');

        return $rate === null ? null : substr((string) $rate, 0, 10);
    }

    /** The month from which this member is really charged. The month for everyone counts only for those without their own. */
    public function chargedFrom(Member $member): string
    {
        $everyone = $member->fee_from === null ? $this->settings->get(Settings::FEES)['start_month'] : null;

        return max(self::firstMonth($member), $everyone ?? '', $this->earliest() ?? '');
    }

    /** The months of this time are not charged, and unpaid ones that were charged are waived (rules S8 and S9). */
    public function exempt(Member $member, string $from, ?string $to, string $reason, User $by): void
    {
        $this->ledger->change(function () use ($member, $from, $to, $reason, $by): void {
            $member = Member::query()->lockForUpdate()->findOrFail($member->id);
            Refuse::when($to !== null && $to < $from, 'to_month', __('The last month cannot be before the first.'));
            $overlaps = $member->feeExemptions()->where(fn (Query $query) => $query->whereNull('to_month')->orWhere('to_month', '>=', $from))->when($to !== null, fn (Query $query) => $query->where('from_month', '<=', $to))->exists();
            Refuse::when($overlaps, 'from_month', __('This member already has an exemption in some of these months.'));
            $member->feeExemptions()->create(['from_month' => $from, 'to_month' => $to, 'reason' => $reason, 'approved_by' => $by->id]);

            $unpaid = self::dues()->where('member_id', $member->id)->where('unpaid', '>', 0)->where('month', '>=', $from)->when($to !== null, fn (Builder $query) => $query->where('month', '<=', $to))->pluck('id');
            MembershipDue::query()->whereKey($unpaid)->orderBy('month')->get()->each(fn (MembershipDue $due) => $this->forgive($due, $reason, $by));
        });
    }

    /** Months after this one are charged again. Months that were waived stay waived. */
    public function endExemption(FeeExemption $exemption, string $to): void
    {
        $this->ledger->change(function () use ($exemption, $to): void {
            $exemption = FeeExemption::query()->lockForUpdate()->findOrFail($exemption->id);
            Refuse::when($to < $exemption->from_month->toDateString(), 'to_month', __('The last month cannot be before the first.'));
            Refuse::when($exemption->to_month !== null && $to > $exemption->to_month->toDateString(), 'to_month', __('This only ends an exemption earlier. Add a new one for later months.'));
            $exemption->update(['to_month' => $to]);
        });
    }

    /** What is left of a month will not be asked for. This is neither income nor expense (rule S10). */
    public function waive(MembershipDue $due, string $reason, User $by): void
    {
        $this->ledger->change(function () use ($due, $reason, $by): void {
            Refuse::when(! self::dues()->where('id', $due->id)->where('unpaid', '>', 0)->exists(), 'reason', __('Nothing is unpaid for this month. Reload the page.'));
            $this->forgive(MembershipDue::query()->lockForUpdate()->findOrFail($due->id), $reason, $by);
        });
    }

    /** For a month that was waived by mistake. */
    public function restore(MembershipDue $due): void
    {
        $this->ledger->change(function () use ($due): void {
            $due = MembershipDue::query()->lockForUpdate()->findOrFail($due->id);
            Refuse::when($due->waived_at === null, 'due', __('This month is not waived. Reload the page.'));
            $due->update(['waived_amount' => '0.00', 'waived_at' => null, 'waived_by' => null, 'waive_reason' => null]);
            Audit::write('due_restored', 'fees', $due, $due->auditLabel());
        });
    }

    /** A new rate starts in a month that nobody was charged for yet, so it changes no old month (rule S4). */
    public function addRate(MemberType $type, string $from, bool $applies, string $amount): void
    {
        $this->ledger->change(function () use ($type, $from, $applies, $amount): void {
            $this->mustBeFree(FeeRate::query()->where('member_type_id', $type->id), $from);
            FeeRate::create(['member_type_id' => $type->id, 'effective_from' => $from, 'is_applicable' => $applies, 'amount' => $applies ? $amount : '0.00']);
        });
    }

    /** @param  Query<FeeRate>  $rates  The other rates of the same type */
    private function mustBeFree(Query $rates, string $from): void
    {
        Refuse::when((clone $rates)->where('effective_from', $from)->exists(), 'effective_from', __('There is already a rate from this month. Remove it first.'));
        $until = (clone $rates)->where('effective_from', '>', $from)->min('effective_from');
        $charged = MembershipDue::query()->where('source', MembershipDue::SYSTEM)->whereIn('fee_rate_id', (clone $rates)->select('id'))
            ->where('month', '>=', $from)->when($until !== null, fn (Query $query) => $query->where('month', '<', $until))->max('month');
        Refuse::when($charged !== null, 'effective_from', __('Members of this type were already charged up to :month. Choose a later month.', ['month' => self::monthName((string) $charged)]));
    }

    /**
     * Another first month or amount for a rate, until one of its months was paid here or waived. Its months are charged again at once (rule S19).
     * Saving it as it was changes nothing, or the unpaid rest of a month from the old books would be lost.
     *
     * @return int How many months were charged
     */
    public function changeRate(FeeRate $rate, string $from, bool $applies, string $amount): int
    {
        return $this->ledger->change(function () use ($rate, $from, $applies, $amount): int {
            $rate = FeeRate::query()->lockForUpdate()->findOrFail($rate->id);
            $rate->fill(['effective_from' => $from, 'is_applicable' => $applies, 'amount' => $applies ? $amount : '0.00']);

            if (! $rate->isDirty()) {
                return 0;
            }

            $this->takeBack(MembershipDue::query()->where('fee_rate_id', $rate->id), 'effective_from');
            $this->mustBeFree(FeeRate::query()->where('member_type_id', $rate->member_type_id)->whereKeyNot($rate->id), $from);
            $rate->save();

            return $this->createDues();
        });
    }

    /** For a rate that was written wrongly. Its months are charged again with the rate that then counts (rule S19). */
    public function removeRate(FeeRate $rate): void
    {
        $this->ledger->change(function () use ($rate): void {
            $rate = FeeRate::query()->lockForUpdate()->findOrFail($rate->id);
            $this->takeBack(MembershipDue::query()->where('fee_rate_id', $rate->id), 'rate');
            $rate->delete();
        });
    }

    /**
     * The first month for everyone, and how far ahead people may pay. A later first month takes back what was charged before it.
     * The month stays as it is once a fee was taken here (rule S24).
     *
     * @param  bool  $forAll  A new first month also moves the active members who joined later, or who had the old one.
     *                        Members with another month of their own keep it (rule S22).
     * @return int How many months were charged
     */
    public function configure(?string $start, int $maxAdvance, bool $forAll = false): int
    {
        return $this->ledger->change(function () use ($start, $maxAdvance, $forAll): int {
            $was = $this->settings->fresh(Settings::FEES)['start_month'];
            Refuse::when($start !== $was && $this->hasTaken(), 'start_month', __('Fees have already been taken in this software, so this month cannot change any more.'));
            $moves = $forAll && $start !== null && $start !== $was;

            if ($moves) {
                Member::query()->where('status', MemberStatus::Active)->where(fn (Query $query) => $query->whereNull('fee_from')->when($was !== null, fn (Query $query) => $query->orWhere('fee_from', $was)))
                    ->orderBy('id')->lockForUpdate()->get()
                    ->filter(fn (Member $member): bool => $member->fee_from !== null || self::monthAfterJoining($member) > $start)
                    ->each(function (Member $member) use ($start): void {
                        $this->move($member, $start, 'start_month');
                    });
            }

            $dues = MembershipDue::query()->where('source', MembershipDue::SYSTEM);
            $this->takeBack($start === null ? $dues : $dues->where('month', '<', $start)->whereIn('member_id', Member::query()->whereNull('fee_from')->select('id')), 'start_month');
            $this->settings->put(Settings::FEES, ['start_month' => $start, 'max_advance' => $maxAdvance]);

            return $moves ? $this->createDues() : 0;
        });
    }

    /**
     * Who can pay a fee now: everyone with an unpaid month, and everyone who will owe a coming one.
     *
     * @return list<array<string, mixed>>
     */
    public function payers(?int $memberId = null): array
    {
        $rates = $this->rates();
        $start = $this->settings->get(Settings::FEES)['start_month'];
        $next = CarbonImmutable::parse(self::thisMonth())->addMonth()->toDateString();
        /** @var array<int, array{paisa: int, months: int, first: string, last: string, one: string}> $owed */
        $owed = [];

        foreach (self::owed()->when($memberId, fn (Builder $query) => $query->where('member_id', $memberId))->groupBy('member_id')->selectRaw("member_id, sum(unpaid) as unpaid, count(*) as months, min(month) as first, max(month) as last, substring_index(group_concat(unpaid order by month), ',', 1) as one")->get() as $due) {
            $owed[(int) $due->member_id] = ['paisa' => Money::toPaisa($due->unpaid), 'months' => (int) $due->months, 'first' => $due->first, 'last' => $due->last, 'one' => $due->one];
        }

        // Also what is not charged yet, because taking a payment charges it first.
        foreach ($this->missing($memberId) as ['member_id' => $id, 'month' => $month, 'rate' => $rate]) {
            $before = $owed[$id] ?? ['paisa' => 0, 'months' => 0, 'first' => $month, 'last' => $month, 'one' => $rate->amount];
            $owed[$id] = ['paisa' => $before['paisa'] + Money::toPaisa($rate->amount), 'months' => $before['months'] + 1, 'first' => min($before['first'], $month), 'last' => max($before['last'], $month), 'one' => $month < $before['first'] ? $rate->amount : $before['one']];
        }

        return array_values($this->withHistory()->when($memberId, fn (Query $query) => $query->whereKey($memberId))->where(fn (Query $query) => $query->where('status', MemberStatus::Active)->orWhereIn('members.id', array_keys($owed)))->orderBy('member_no')->get()
            ->map(fn (Member $member): array => [
                ...$member->summary(),
                'owed' => Money::fromPaisa($owed[$member->id]['paisa'] ?? 0),
                'months' => $owed[$member->id]['months'] ?? 0,
                'first' => $owed[$member->id]['first'] ?? null,
                'last' => $owed[$member->id]['last'] ?? null,
                'fee' => $fee = $start === null ? null : $this->rateFor($member, max($start, $next), $rates)?->amount,
                // What is unpaid of the oldest month, or else what the next one costs.
                'one' => $owed[$member->id]['one'] ?? $fee,
            ])
            ->filter(fn (array $member): bool => $member['months'] > 0 || $member['fee'] !== null)->all());
    }

    /** Such as "January 2026" in the reader's language. */
    public static function monthName(string $month): string
    {
        // Carbon still has the old spelling of January, which the screens do not use.
        return str_replace('জানুয়ারী', 'জানুয়ারি', Digits::show(CarbonImmutable::parse($month)->locale(app()->getLocale())->isoFormat('MMMM YYYY')));
    }

    /** @return list<string> */
    private static function months(string $from, string $to): array
    {
        $months = [];

        for ($month = CarbonImmutable::parse($from); $month->toDateString() <= $to; $month = $month->addMonth()) {
            $months[] = $month->toDateString();
        }

        return $months;
    }

    /**
     * Divide money over the unpaid months, the oldest first, and then over coming months (rules S12 to S14).
     *
     * @return list<array{month: string, due_id: int|null, rate: FeeRate|null, paisa: int}>
     */
    private function divide(Member $member, int $paisa, string $field): array
    {
        ['start_month' => $start, 'max_advance' => $advance] = $this->settings->fresh(Settings::FEES);
        $rates = $this->rates();
        $now = CarbonImmutable::parse(self::thisMonth());
        $charged = self::dues()->where('member_id', $member->id)->orderBy('month')->get(['id', 'month', 'unpaid'])->keyBy('month');
        $open = $charged->filter(fn (object $due): bool => Money::toPaisa($due->unpaid) > 0)
            ->map(fn (object $due): array => ['month' => (string) $due->month, 'due_id' => (int) $due->id, 'rate' => null, 'paisa' => Money::toPaisa($due->unpaid)])->values()->all();

        foreach ($start === null ? [] : self::months(max($start, $now->addMonth()->toDateString()), $now->addMonths($advance)->toDateString()) as $month) {
            $rate = $charged->has($month) ? null : $this->rateFor($member, $month, $rates);

            if ($rate !== null) {
                $open[] = ['month' => $month, 'due_id' => null, 'rate' => $rate, 'paisa' => Money::toPaisa($rate->amount)];
            }
        }

        usort($open, fn (array $a, array $b): int => $a['month'] <=> $b['month']);
        Refuse::when($open === [], $field, __('This member has no monthly fee to pay. Write the money as a donation.'));
        $most = array_sum(array_column($open, 'paisa'));
        Refuse::when($paisa > $most, $field, __('At most :amount can be paid now, up to :month.', ['amount' => Money::show($most), 'month' => self::monthName($open[count($open) - 1]['month'])]));
        $parts = [];

        foreach ($open as $part) {
            if ($paisa > 0) {
                $parts[] = [...$part, 'paisa' => min($paisa, $part['paisa'])];
                $paisa -= $part['paisa'];
            }
        }

        return $parts;
    }

    /**
     * What the member owes for a month, by their status, type and exemptions on its first day (rules S1 and S22). Null means nothing.
     *
     * @param  Items<int, Collection<int, FeeRate>>  $rates
     */
    private function rateFor(Member $member, string $month, Items $rates): ?FeeRate
    {
        if ($month < self::firstMonth($member) || $member->feeExemptions->contains(fn (FeeExemption $exemption): bool => $exemption->covers($month))) {
            return null;
        }

        $status = $member->statusHistory->last(fn ($change): bool => $change->effective_on->toDateString() <= $month);
        $type = $member->typeHistory->last(fn ($change): bool => $change->effective_on->toDateString() <= $month);

        if ($member->fee_from !== null && ! in_array($member->status, [MemberStatus::Pending, MemberStatus::Rejected], true)) {
            // Chosen by a person, who knows more than a history that starts when the member was entered (rule S22).
            $type ??= $member->typeHistory->first();
            $isActive = in_array($status?->to_status, [null, MemberStatus::Pending, MemberStatus::Active], true);
        } else {
            $isActive = $status?->to_status === MemberStatus::Active;
        }

        if ($type === null || ! $isActive) {
            return null;
        }

        $rate = $rates->get($type->to_type_id)?->last(fn (FeeRate $rate): bool => $rate->effective_from->toDateString() <= $month);

        return $rate?->is_applicable ? $rate : null;
    }

    /** @return Items<int, Collection<int, FeeRate>> By member type, the oldest first */
    private function rates(): Items
    {
        return FeeRate::query()->orderBy('effective_from')->get()->groupBy('member_type_id')->toBase();
    }

    /** @return Query<Member> With what rateFor() reads */
    private function withHistory(): Query
    {
        $inOrder = fn ($history) => $history->orderBy('effective_on')->orderBy('id');

        return Member::query()->with(['statusHistory' => $inOrder, 'typeHistory' => $inOrder, 'feeExemptions']);
    }

    /**
     * @param  list<array{member_id: int, amount: string, reference_no: string|null, donation?: string|null, donation_category_id?: int|null}>  $payments
     * @param  array{transaction_date: string, financial_account_id: int, payment_method_id: int}  $details
     */
    private function savedBefore(array $payments, array $details, string $key, User $by): bool
    {
        $saved = Transaction::query()->where('collection_batch', $key)->where('is_reversal', false)->with('category')->get();

        if ($saved->isEmpty()) {
            return false;
        }

        $line = fn (int|string|null ...$values): string => json_encode(array_map(strval(...), $values), JSON_THROW_ON_ERROR);
        $was = $saved->map(fn (Transaction $entry): string => $line($entry->member_id, $entry->category?->system_key === Category::MEMBERSHIP_FEE ? null : $entry->category_id, Money::toPaisa($entry->amount), $entry->reference_no, $entry->transaction_date->toDateString(), $entry->financial_account_id, $entry->payment_method_id, $entry->created_by));
        $sent = fn (array $payment, ?int $category, string $amount): string => $line($payment['member_id'], $category, Money::toPaisa($amount), $payment['reference_no'], $details['transaction_date'], $details['financial_account_id'], $details['payment_method_id'], $by->id);
        $is = collect($payments)->flatMap(fn (array $payment): array => [
            $sent($payment, null, $payment['amount']),
            ...(isset($payment['donation'], $payment['donation_category_id']) ? [$sent($payment, $payment['donation_category_id'], $payment['donation'])] : []),
        ]);
        Refuse::when($was->sort()->values()->all() !== $is->sort()->values()->all(), 'transaction_date', __('These payments were already saved. Open the page again for new ones.'));

        return true;
    }

    private function forgive(MembershipDue $due, string $reason, User $by): void
    {
        $left = Money::toPaisa((string) self::dues()->where('id', $due->id)->value('unpaid'));
        $due->update(['waived_amount' => Money::fromPaisa(Money::toPaisa($due->waived_amount) + $left), 'waived_at' => now(), 'waived_by' => $by->id, 'waive_reason' => $reason]);
        Audit::write('due_waived', 'fees', $due, $due->auditLabel(), null, ['amount' => Money::fromPaisa($left)], $reason);
    }

    /** Whether a fee was taken in this software. Payments from the old books, and those that were reversed, do not count (rule S24). */
    public function hasTaken(): bool
    {
        return DB::table('fee_allocations')->join('transactions', 'transactions.id', '=', 'fee_allocations.transaction_id')->whereNull('released_at')->where('is_historical', false)->exists();
    }

    /** @return list<int> The rates that can no longer be changed or deleted */
    public function lockedRates(): array
    {
        return array_values($this->touched(MembershipDue::query()->whereNotNull('fee_rate_id'))->distinct()->pluck('fee_rate_id')->map(intval(...))->all());
    }

    /**
     * Months that were waived, or paid in this software, also when that payment was reversed. Payments from the old books never count (rule S24).
     *
     * @param  Query<MembershipDue>  $dues
     * @return Query<MembershipDue>
     */
    private function touched(Query $dues): Query
    {
        return $dues->where(fn (Query $query) => $query->whereNotNull('waived_at')->orWhereHas('allocations', fn (Query $query) => $query
            ->whereIn('transaction_id', Transaction::query()->where('is_historical', false)->select('id'))));
    }

    /**
     * Remove months that were charged by mistake, but only when nobody has paid them here or waived any of them.
     * What was paid in the old books stays paid: such a month is no longer charged by a rate, and nothing more is asked for it (rule S24).
     * A month whose old payment was reversed keeps its row, which that payment still names, but counts as taken back.
     *
     * @param  Query<MembershipDue>  $dues
     */
    private function takeBack(Query $dues, string $field): void
    {
        Refuse::when($this->touched(clone $dues)->exists(), $field, __('Some of these months were already paid or waived, so this cannot change.'));
        $kept = (clone $dues)->whereHas('allocations')->with('member')->withSum(['allocations as paid' => fn (Query $query) => $query->whereNull('released_at')], 'amount')->orderBy('id')->get();
        $removed = $dues->whereDoesntHave('allocations')->delete();

        foreach ($kept as $due) {
            $was = $due->amount;
            $paid = $due->getAttribute('paid');
            $due->update(['amount' => $paid ?? $was, 'source' => MembershipDue::ADVANCE, 'fee_rate_id' => null]);

            if ($paid === null) {
                $removed++;
            } elseif ($due->amount !== $was) {
                Audit::write('due_settled', 'fees', $due, $due->auditLabel(), ['amount' => $was], ['amount' => $due->amount]);
            }
        }

        if ($removed > 0) {
            Audit::write('dues_removed', 'fees', null, null, ['months' => $removed]);
        }
    }
}
