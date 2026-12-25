<?php

use App\Enums\MeetingStatus;
use App\Models\AuditLog;
use App\Models\Committee;
use App\Models\CommitteeMember;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Position;
use App\Services\Meetings;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
    $this->committee = Committee::create(['name_bn' => 'কার্যনির্বাহী কমিটি', 'type' => 'executive', 'starts_on' => '2026-01-01', 'ends_on' => '2027-12-31', 'status' => 'active']);
    [$this->rahim, $this->karim] = Member::factory()->count(2)->create()->each(fn (Member $member) => sitIn($this->committee, $member))->all();
});

function sitIn(Committee $committee, Member $member, string $from = '2026-01-01', ?string $to = null): CommitteeMember
{
    return CommitteeMember::create(['committee_id' => $committee->id, 'member_id' => $member->id, 'position_id' => Position::query()->where('name_en', 'Executive Member')->sole()->id, 'started_on' => $from, 'ended_on' => $to]);
}

function meetingOn(string $date): Meeting
{
    test()->post('/meetings', ['committee_id' => test()->committee->id, 'title' => "সভা {$date}", 'held_on' => $date, 'place' => '', 'minutes' => ''])->assertSessionHasNoErrors();

    return Meeting::query()->latest('id')->first();
}

/** @param  array<int, string>  $marks */
function attend(Meeting $meeting, array $marks)
{
    return test()->put("/meetings/{$meeting->id}/attendance", ['marks' => collect($marks)->map(fn (string $status, int $id): array => ['member_id' => $id, 'status' => $status])->values()->all()]);
}

test('a meeting belongs to a started committee and falls within its dates', function () {
    $form = ['committee_id' => $this->committee->id, 'title' => 'সভা', 'held_on' => '2025-12-31'];
    $this->post('/meetings', $form)->assertSessionHasErrors('held_on');
    $draft = Committee::create(['name_bn' => 'খসড়া', 'type' => 'sub', 'starts_on' => '2026-01-01', 'status' => 'draft']);
    $this->post('/meetings', [...$form, 'committee_id' => $draft->id, 'held_on' => '2026-06-01'])->assertSessionHasErrors('committee_id');
    expect(Meeting::query()->count())->toBe(0);
});

test('attendance needs everyone who was in the committee on that day, and nobody else', function () {
    sitIn($this->committee, $left = Member::factory()->create(), '2026-01-01', '2026-03-01');
    sitIn($this->committee, $later = Member::factory()->create(), '2026-06-01');
    $meeting = meetingOn('2026-02-01');
    $all = [$this->rahim->id => 'present', $this->karim->id => 'absent', $left->id => 'excused'];

    attend($meeting, [$this->rahim->id => 'present'])->assertSessionHasErrors('marks');
    attend($meeting, $all + [$later->id => 'present'])->assertSessionHasErrors('marks');
    attend($meeting, $all)->assertSessionHasNoErrors();
    expect($meeting->fresh()->status)->toBe(MeetingStatus::Held)->and($meeting->attendances()->count())->toBe(3)
        ->and(AuditLog::query()->where('event', 'attendance_recorded')->count())->toBe(1);

    // The same marks again change nothing, so they are not logged.
    attend($meeting, $all)->assertSessionHasNoErrors();
    expect(AuditLog::query()->where('event', 'attendance_recorded')->count())->toBe(1);
    $this->put("/meetings/{$meeting->id}", ['title' => 'সভা', 'held_on' => '2026-07-01'])->assertSessionHasErrors('held_on');
});

test('a meeting in the future or a cancelled one has no attendance', function () {
    $marks = [$this->rahim->id => 'present', $this->karim->id => 'present'];
    attend(meetingOn('2027-01-10'), $marks)->assertSessionHasErrors('marks');
    $meeting = meetingOn('2026-05-01');
    $this->put("/meetings/{$meeting->id}", ['title' => 'সভা', 'held_on' => '2026-05-01', 'status' => 'cancelled'])->assertSessionHasNoErrors();
    attend($meeting, $marks)->assertSessionHasErrors('marks');
});

test('two absences in a row ask for an explanation, and an excuse or an answer ends that', function () {
    $come = fn (string $date, string $karim): Meeting => tap(meetingOn($date), fn (Meeting $meeting) => attend($meeting, [$this->rahim->id => 'present', $this->karim->id => $karim])->assertSessionHasNoErrors());
    $waiting = fn (): array => Meetings::reminders()->pluck('member_id')->all();

    $come('2026-02-01', 'absent');
    $come('2026-03-01', 'excused');
    $come('2026-04-01', 'absent');
    expect($waiting())->toBe([]);
    $come('2026-05-01', 'absent');
    $last = $come('2026-06-01', 'absent');
    expect($waiting())->toBe([$this->karim->id]);
    $this->get('/meetings')->assertInertia(fn ($page) => $page->has('reminders', 1)->where('reminders.0.meeting_id', $last->id));
    $this->get('/dashboard')->assertInertia(fn ($page) => $page->where('reminders', 1));

    $mark = $last->attendances()->where('member_id', $this->karim->id)->sole();
    $this->put("/meetings/{$last->id}/attendance/{$mark->id}/explanation", ['explanation' => 'অসুস্থ ছিলেন', 'explained_on' => '2026-06-05'])->assertSessionHasNoErrors();
    expect($waiting())->toBe([]);
    $present = $last->attendances()->where('member_id', $this->rahim->id)->sole();
    $this->put("/meetings/{$last->id}/attendance/{$present->id}/explanation", ['explanation' => 'ভুল', 'explained_on' => '2026-06-05'])->assertSessionHasErrors('explanation');
});

test('someone who left the committee needs no explanation', function () {
    foreach (['2026-02-01', '2026-03-01'] as $date) {
        attend(meetingOn($date), [$this->rahim->id => 'present', $this->karim->id => 'absent']);
    }

    expect(Meetings::reminders()->count())->toBe(1);
    CommitteeMember::query()->where('member_id', $this->karim->id)->sole()->update(['ended_on' => '2026-04-01']);
    expect(Meetings::reminders()->count())->toBe(0);
});
