<?php

namespace App\Services;

use App\Enums\Ability;
use App\Enums\MemberStatus;
use App\Enums\TransactionType;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Models\Notice;
use App\Models\ReversalRequest;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Who hears about what, under the bell (rules N1 to N8).
 *
 * It listens to the audit log, inside the transaction of the change, so a change that is undone tells nobody. A notice
 * keeps only what happened and to which record. Names and amounts are looked up for whoever reads it, with the
 * permissions they have then.
 */
class Notices
{
    /** Work that waits for a decision, and is over for everyone once somebody decides. */
    private const EXPENSE_WAITS = ['expense.approve', 'expense.post'];

    private const DRAFT_WAITS = [...self::EXPENSE_WAITS, 'income.post'];

    private const SEES_ENTRY = [Ability::TransactionsView];

    private const SEES_MEMBER = [Ability::MembersView];

    /** Which permissions a reminder needs. */
    private const REMINDERS = [
        'remind.expenses' => [Ability::TransactionsView, Ability::ExpensesApprove],
        'remind.reversals' => [Ability::TransactionsView, Ability::ReversalsApprove],
        'remind.members' => [Ability::MembersView, Ability::MembersApprove],
        'remind.meetings' => [Ability::MeetingsView],
        'remind.fees' => [Ability::FeesView, Ability::FeesCollect],
    ];

    /** People named in a reminder. */
    private const LISTED = 5;

    public function __construct(private readonly Transactions $transactions) {}

    public function hear(AuditLog $log, Model $subject): void
    {
        match (true) {
            $subject instanceof Transaction => $this->entry($log, $subject),
            $subject instanceof Member => $this->member($log, $subject),
            $subject instanceof ImportBatch => $this->import($log, $subject),
            default => null,
        };
    }

    private function entry(AuditLog $log, Transaction $entry): void
    {
        // The old books are brought in all at once, and nobody has to do anything about them.
        if ($entry->is_historical) {
            return;
        }

        $this->knownTo($log, $entry);
        $writer = $entry->created_by;

        switch ($log->event) {
            case 'created':
                if ($entry->type === TransactionType::Income && User::query()->find($writer)?->can(Ability::IncomePost->value) === false) {
                    $this->tell('income.post', $this->people([...self::SEES_ENTRY, Ability::IncomePost]), $log, $entry);
                }
                break;
            case 'submitted':
                $this->tell('expense.approve', $this->people([...self::SEES_ENTRY, Ability::ExpensesApprove])->filter(fn (User $user): bool => $this->transactions->mayApprove($entry, $user)), $log, $entry);
                break;
            case 'updated':
                $this->close(self::EXPENSE_WAITS, $entry);
                break;
            case 'approved':
                $this->close(self::EXPENSE_WAITS, $entry);
                $theirs = $this->people(self::SEES_ENTRY, [$writer, $entry->submitted_by]);
                $this->tell('expense.approved', $theirs, $log, $entry);
                $this->tell('expense.post', $this->people([...self::SEES_ENTRY, Ability::ExpensesPost])->except($theirs->modelKeys()), $log, $entry);
                break;
            case 'returned':
                $this->close(self::EXPENSE_WAITS, $entry);
                // Returning has just emptied who sent it.
                $this->tell('expense.returned', $this->people(self::SEES_ENTRY, [$writer, $entry->getPrevious()['submitted_by'] ?? null]), $log, $entry);
                break;
            case 'posted':
            case 'cancelled':
                $this->close(self::DRAFT_WAITS, $entry);
                $this->tell("entry.{$log->event}", $this->people(self::SEES_ENTRY, [$writer]), $log, $entry);
                break;
            case 'reversal_requested':
                $this->tell('reversal.approve', $this->people([...self::SEES_ENTRY, Ability::ReversalsApprove]), $log, $entry);
                break;
            case 'reversed':
            case 'reversal_refused':
                $this->close(['reversal.approve'], $entry);
                $asker = $entry->reversalRequests()->latest('id')->first()?->requested_by;
                $isReversed = $log->event === 'reversed';
                $this->tell($isReversed ? 'reversal.approved' : 'reversal.refused', $this->people(self::SEES_ENTRY, [$asker]), $log, $entry);

                if ($isReversed && $writer !== $asker) {
                    $this->tell('entry.reversed', $this->people(self::SEES_ENTRY, [$writer]), $log, $entry);
                }
                break;
        }
    }

    private function member(AuditLog $log, Member $member): void
    {
        if ($log->event === 'deleted') {
            $this->about($member)->delete();

            return;
        }

        $this->knownTo($log, $member);

        // Members of an import are one message together.
        if ($log->event === 'created' && $member->status === MemberStatus::Pending && $member->import_batch_id === null) {
            $this->tell('member.approve', $this->people([...self::SEES_MEMBER, Ability::MembersApprove]), $log, $member);
        }

        if ($log->event !== 'status_changed' || ($log->old_values['status'] ?? null) !== MemberStatus::Pending->value) {
            return;
        }

        $this->close(['member.approve'], $member);

        if ($member->import_batch_id === null) {
            $this->tell($member->status === MemberStatus::Active ? 'member.approved' : 'member.rejected', $this->people(self::SEES_MEMBER, [$member->created_by]), $log, $member);
        } elseif ($this->waitingOf($member->import_batch_id) === 0) {
            $this->about((new ImportBatch)->forceFill(['id' => $member->import_batch_id]))->whereNull('read_at')->update($this->nowRead());
        }
    }

    private function import(AuditLog $log, ImportBatch $batch): void
    {
        if ($log->event === 'import_undone') {
            $this->about($batch)->delete();
        }

        if ($log->event === 'import_accepted' && ($count = $this->waitingOf($batch->id)) > 0) {
            $this->tell('members.approve', $this->people([...self::SEES_MEMBER, Ability::MembersApprove]), $log, $batch, ['count' => $count]);
        }
    }

    private function waitingOf(int $batchId): int
    {
        return Member::query()->where('import_batch_id', $batchId)->where('status', MemberStatus::Pending)->count();
    }

    /**
     * Active users with all of these permissions, or only those of them who are named.
     *
     * @param  list<Ability>  $abilities
     * @param  list<int|null>|null  $only
     * @return Collection<int, User>
     */
    private function people(array $abilities, ?array $only = null): Collection
    {
        return User::query()->where('is_active', true)->when($only !== null, fn (Builder $query) => $query->whereKey(array_filter($only ?? [])))
            ->with('roles.permissions', 'permissions')->get()
            ->filter(fn (User $user): bool => $this->may($user, $abilities));
    }

    /** @param  list<Ability>  $abilities */
    private function may(User $user, array $abilities): bool
    {
        return $user->can(array_column($abilities, 'value'));
    }

    /**
     * Never tells the person who did it.
     *
     * @param  Collection<int, User>  $people
     * @param  array<string, int>  $data
     */
    private function tell(string $kind, Collection $people, AuditLog $log, Model $subject, array $data = []): void
    {
        // The reason stays in the audit log, and is read from there.
        $data += $log->reason === null ? [] : ['log' => $log->id];

        Notice::query()->insert($people->except([$log->user_id])->map(fn (User $user): array => [
            'user_id' => $user->id, 'kind' => $kind, 'subject_type' => class_basename($subject), 'subject_id' => $subject->getKey(),
            'actor_id' => $log->user_id, 'data' => $data === [] ? null : json_encode($data), 'created_at' => now(),
        ])->values()->all());
    }

    /**
     * What waited is dealt with, so it is no longer new to anyone.
     *
     * @param  list<string>  $kinds
     */
    private function close(array $kinds, Model $subject): void
    {
        $this->about($subject)->whereIn('kind', $kinds)->whereNull('read_at')->update($this->nowRead());
    }

    /** Whoever does something with a record has seen it. */
    private function knownTo(AuditLog $log, Model $subject): void
    {
        $this->about($subject)->where('user_id', $log->user_id)->whereNull('read_at')->update($this->nowRead());
    }

    /** @return Builder<Notice> */
    private function about(Model $subject): Builder
    {
        return Notice::query()->where('subject_type', class_basename($subject))->where('subject_id', $subject->getKey());
    }

    /** @return array<string, mixed> */
    private function nowRead(): array
    {
        return ['read_at' => now(), 'seen_at' => now()];
    }

    /** The reminders of the day. They take the place of those from before, so that they never pile up. */
    public function remind(User $user): void
    {
        $reminders = fn (): Builder => Notice::query()->where('user_id', $user->id)->whereLike('kind', 'remind.%');

        if ($reminders()->where('created_at', '>=', today())->exists()) {
            return;
        }

        $kinds = array_filter(array_keys(self::REMINDERS), fn (string $kind): bool => ($this->waits($kind, $user)['count'] ?? 0) > 0);

        DB::transaction(function () use ($reminders, $kinds, $user): void {
            $reminders()->delete();
            Notice::query()->insert(array_map(fn (string $kind): array => ['user_id' => $user->id, 'kind' => $kind, 'created_at' => now()], array_values($kinds)));
        });
    }

    /**
     * What a reminder is about, as it is now. Null for someone who may not know, or not do anything about it.
     *
     * @return array{count: int, total?: string, people?: list<array<string, mixed>>}|null
     */
    private function waits(string $kind, User $user): ?array
    {
        if (! isset(self::REMINDERS[$kind]) || ! $this->may($user, self::REMINDERS[$kind])) {
            return null;
        }

        return match ($kind) {
            // Only what has waited since before today: the rest has its own message.
            'remind.expenses' => ['count' => Transaction::query()->atStage('waiting')->where('submitted_at', '<', today())->get()->filter(fn (Transaction $expense): bool => $this->transactions->mayApprove($expense, $user))->count()],
            'remind.reversals' => ['count' => ReversalRequest::query()->waiting()->where('created_at', '<', today())->where('requested_by', '<>', $user->id)->count()],
            'remind.members' => ['count' => Member::query()->where('status', MemberStatus::Pending)->where('created_at', '<', today())->count()],
            'remind.meetings' => $this->absent(),
            default => $this->unpaid(),
        };
    }

    /** @return array{count: int, people: list<array<string, mixed>>} */
    private function absent(): array
    {
        $ids = Meetings::reminders()->orderByDesc('held_on')->pluck('member_id')->unique();

        return ['count' => $ids->count(), 'people' => $this->named($ids->take(self::LISTED)->mapWithKeys(fn (int $id): array => [$id => null])->all())];
    }

    /** @return array{count: int, total: string, people: list<array<string, mixed>>} */
    private function unpaid(): array
    {
        $all = Fees::owed()->selectRaw('coalesce(sum(unpaid), 0.00) as total, count(distinct member_id) as members')->first();
        $most = Fees::owed()->groupBy('member_id')->selectRaw('member_id, sum(unpaid) as amount')->orderByDesc('amount')->orderBy('member_id')->limit(self::LISTED)->pluck('amount', 'member_id');

        return ['count' => (int) $all?->members, 'total' => (string) $all?->total, 'people' => $this->named($most->all())];
    }

    /**
     * @param  array<int, string|null>  $amounts  By the id of the member
     * @return list<array<string, mixed>>
     */
    private function named(array $amounts): array
    {
        $members = Member::query()->whereKey(array_keys($amounts))->get()->keyBy('id');

        return array_map(fn (int $id): array => [...$members[$id]->only(['id', 'name_bn']), 'name' => $members[$id]->name_en ?? $members[$id]->name_bn, 'amount' => $amounts[$id]], array_keys($amounts));
    }

    /**
     * The number on the bell, for what came since it was last opened, and the newest of it.
     *
     * @return array{count: int, last: int}
     */
    public static function newsFor(User $user): array
    {
        $news = Notice::query()->where('user_id', $user->id)->whereNull('seen_at')->toBase()->selectRaw('count(*) as count, coalesce(max(id), 0) as last')->first();

        return ['count' => (int) $news?->count, 'last' => (int) $news?->last];
    }

    /**
     * What the bell and the page show. The words are written there, in the language of the reader.
     *
     * @param  Collection<int, Notice>  $notices
     * @return list<array<string, mixed>>
     */
    public function describe(Collection $notices, User $reader): array
    {
        $ids = fn (string $type): array => $notices->where('subject_type', $type)->pluck('subject_id')->unique()->all();
        $entries = $this->may($reader, self::SEES_ENTRY) ? Transaction::query()->with(Transaction::NAMES)->findMany($ids('Transaction'))->keyBy('id') : collect();
        $members = $this->may($reader, self::SEES_MEMBER) ? Member::query()->findMany($ids('Member'))->keyBy('id') : collect();
        $reasons = AuditLog::query()->whereKey($notices->pluck('data.log')->filter()->all())->pluck('reason', 'id');
        $names = User::query()->whereKey($notices->pluck('actor_id')->filter()->unique()->all())->pluck('name', 'id');
        $sees = $reader->can(Ability::BeneficiariesView->value);

        return array_values($notices->map(function (Notice $notice) use ($reader, $entries, $members, $reasons, $names, $sees): array {
            $entry = $notice->subject_type === 'Transaction' ? $entries->get($notice->subject_id)?->summary($sees) : null;
            $member = $notice->subject_type === 'Member' ? $members->get($notice->subject_id)?->summary() : null;

            return [
                'id' => $notice->id,
                'kind' => $notice->kind,
                'at' => $notice->created_at->toIso8601String(),
                'is_read' => $notice->read_at !== null,
                'actor' => $names->get($notice->actor_id),
                'entry' => $entry,
                'member' => $member,
                'reason' => $entry === null && $member === null ? null : $reasons->get($notice->data['log'] ?? 0),
                'waits' => $notice->subject_type === null ? $this->waits($notice->kind, $reader) : (isset($notice->data['count']) ? ['count' => $notice->data['count']] : null),
            ];
        })->all());
    }

    /** The page that a notice leads to, or the list of notices for someone who may not open it any more. */
    public function addressOf(Notice $notice, User $reader): string
    {
        $sees = fn (array $abilities, string $address): string => $this->may($reader, $abilities) ? $address : '/notifications';

        return match (true) {
            $notice->subject_type === 'Transaction' => $sees(self::SEES_ENTRY, "/transactions/{$notice->subject_id}"),
            $notice->subject_type === 'Member' => $sees(self::SEES_MEMBER, "/members/{$notice->subject_id}"),
            $notice->subject_type === 'ImportBatch' => $sees(self::SEES_MEMBER, '/members?status=pending'),
            default => $sees(self::REMINDERS[$notice->kind] ?? self::SEES_ENTRY, match ($notice->kind) {
                'remind.expenses' => '/transactions?stage=waiting',
                'remind.reversals' => '/transactions?stage=reversal_waiting',
                'remind.members' => '/members?status=pending',
                'remind.meetings' => '/meetings',
                'remind.fees' => '/fees',
                default => '/notifications',
            }),
        };
    }
}
