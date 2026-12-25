<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\User;
use App\Support\Refuse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Adds members and changes their type and status, keeping the history (rules M1 to M9). */
class MemberRegister
{
    public function __construct(private readonly Responsibilities $responsibilities) {}

    /**
     * New members wait for approval. An import may give another status.
     *
     * @param  array<string, mixed>  $details
     */
    public function add(array $details, MemberStatus $status = MemberStatus::Pending, ?string $note = null): Member
    {
        return DB::transaction(function () use ($details, $status, $note): Member {
            DB::table('number_sequences')->where('name', 'members')->lockForUpdate()->first();
            $next = $this->nextNumber();
            $details['member_no'] ??= $next;
            $member = Member::create([...$details, 'status' => $status]);
            DB::table('number_sequences')->where('name', 'members')->update(['next_number' => max($next, $member->member_no + 1)]);
            $on = $member->joined_on->toDateString();

            $member->statusHistory()->create(['to_status' => $status, 'effective_on' => $on, 'reason' => $note, 'changed_by' => Auth::id()]);
            $member->typeHistory()->create(['to_type_id' => $member->member_type_id, 'effective_on' => $on, 'reason' => $note, 'changed_by' => Auth::id()]);

            return $member;
        }, 3);
    }

    /** After every number ever given, also when its member was removed by undoing an import. */
    public function nextNumber(): int
    {
        return max((int) DB::table('number_sequences')->where('name', 'members')->value('next_number'), (int) Member::query()->max('member_no') + 1);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public function update(Member $member, array $details): void
    {
        DB::transaction(function () use ($member, $details): void {
            $member = $this->lock($member);
            $from = $member->type;
            $typeId = (int) ($details['member_type_id'] ?? $from->id);
            $member->update($details);

            if ($typeId !== $from->id) {
                $to = MemberType::query()->findOrFail($typeId);
                $member->typeHistory()->create([
                    'from_type_id' => $from->id, 'to_type_id' => $to->id, 'effective_on' => today(), 'changed_by' => Auth::id(),
                ]);
                Audit::write('type_changed', 'members', $member, $member->auditLabel(), ['member_type' => $from->name_bn], ['member_type' => $to->name_bn]);
            }
        });
    }

    public function decide(Member $member, bool $approved, string $on, ?string $reason, User $by): void
    {
        $this->move($member, $approved ? MemberStatus::Active : MemberStatus::Rejected, $on, $reason, null, $by, true);
    }

    public function changeStatus(Member $member, MemberStatus $to, string $on, ?string $reason, ?string $hearing, User $by): void
    {
        $this->move($member, $to, $on, $reason, $hearing, $by, false);
    }

    private function move(Member $member, MemberStatus $to, string $on, ?string $reason, ?string $hearing, User $by, bool $deciding): void
    {
        DB::transaction(function () use ($member, $to, $on, $reason, $hearing, $by, $deciding): void {
            $member = $this->lock($member);
            $from = $member->status;

            // Deciding about a new member has its own permission.
            Refuse::when(($from === MemberStatus::Pending) !== $deciding || ! in_array($to, $from->next(), true), 'status', __('This status cannot follow the current one. Reload the page and check.'));
            Refuse::when($to->needsReason() && blank($reason), 'reason', __('Write the reason.'));
            Refuse::when($to === MemberStatus::Suspended && blank($hearing), 'hearing_note', __('Write what the member said in their defence.'));

            $last = $member->statusHistory()->max('effective_on');
            Refuse::when($on > today()->toDateString(), 'effective_on', __('The date cannot be in the future.'));
            Refuse::when($last !== null && $on < substr((string) $last, 0, 10), 'effective_on', __('The date cannot be before the last change of status.'));

            $member->fill(['status' => $to]);

            if ($from === MemberStatus::Pending && $to === MemberStatus::Active) {
                $member->fill(['approved_by' => $by->id, 'approved_at' => now()]);
            }

            $member->save();
            $member->statusHistory()->create([
                'from_status' => $from, 'to_status' => $to, 'effective_on' => $on,
                'reason' => $reason, 'hearing_note' => $hearing, 'changed_by' => $by->id,
            ]);
            Audit::write('status_changed', 'members', $member, $member->auditLabel(), ['status' => $from->value], ['status' => $to->value, 'effective_on' => $on], $reason);
            $this->responsibilities->followStatus($member, $on, $reason);
        }, 3);
    }

    /** Services always lock the member first, then the committee or team. */
    public function lock(Member $member): Member
    {
        return Member::query()->with('type')->lockForUpdate()->findOrFail($member->id);
    }
}
