<?php

use App\Enums\MemberStatus;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    Storage::fake();
});

/** @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function memberInput(array $changes = []): array
{
    return [
        'name_bn' => 'রহিম উদ্দিন', 'mobile' => '০১৭১২-৩৪৫৬৭৮', 'joined_on' => '2026-12-01',
        'member_type_id' => MemberType::query()->firstOrFail()->id, ...$changes,
    ];
}

test('a new member gets the next number and waits for approval', function () {
    Member::factory()->create(['member_no' => 41]);
    $this->actingAs(superAdmin())->post('/members', memberInput())->assertSessionHasNoErrors();

    $member = Member::query()->where('member_no', 42)->sole();
    expect($member->status)->toBe(MemberStatus::Pending)->and($member->mobile)->toBe('01712345678')
        ->and($member->statusHistory()->sole()->to_status)->toBe(MemberStatus::Pending)
        ->and($member->typeHistory()->count())->toBe(1);
});

test('a member keeps an old number, which nobody else can get', function () {
    $this->actingAs(superAdmin())->post('/members', memberInput(['member_no' => '১০৫']))->assertSessionHasNoErrors();
    $this->post('/members', memberInput(['member_no' => '105', 'mobile' => '01812345678']))->assertSessionHasErrors('member_no');

    $member = Member::query()->where('member_no', 105)->sole();
    $this->post("/members/{$member->id}", memberInput(['member_no' => '7']))->assertSessionHasNoErrors();
    expect($member->fresh()->member_no)->toBe(105);
});

test('the same name and mobile needs a confirmation, but a shared family phone does not', function () {
    $this->actingAs(superAdmin())->post('/members', memberInput());
    $this->post('/members', memberInput())->assertSessionHasErrors('confirm_duplicate');
    $this->post('/members', memberInput(['name_bn' => 'করিম উদ্দিন']))->assertSessionHasNoErrors();
    $this->post('/members', memberInput(['confirm_duplicate' => true]))->assertSessionHasNoErrors();
    expect(Member::query()->count())->toBe(3);
});

test('the NID is encrypted, unique and shown only with permission', function () {
    $this->actingAs(superAdmin())->post('/members', memberInput(['nid' => '১২৩৪ ৫৬৭ ৮৯০']))->assertSessionHasNoErrors();
    $member = Member::query()->sole();

    expect(DB::table('members')->value('nid_encrypted'))->not->toContain('1234567890')
        ->and(AuditLog::query()->get()->toJson())->not->toContain('1234567890');

    $this->get("/members/{$member->id}")->assertInertia(fn (Page $page) => $page->where('member.nid', '1234567890'));
    $this->post('/members', memberInput(['name_bn' => 'অন্য', 'nid' => '1234567890']))->assertSessionHasErrors('nid');
    $this->post('/members', memberInput(['name_bn' => 'অন্য', 'nid' => '12345']))->assertSessionHasErrors('nid');

    $this->actingAs(userWith('members.view', 'members.update'))->get("/members/{$member->id}")
        ->assertInertia(fn (Page $page) => $page->where('member.nid', null)->where('member.has_nid', true)->where('documents', null));
    $this->post("/members/{$member->id}", memberInput(['nid' => '']))->assertSessionHasNoErrors();
    expect($member->fresh()->nid_encrypted)->toBe('1234567890');
});

test('approving and rejecting is a separate permission', function () {
    $member = Member::factory()->status(MemberStatus::Pending)->create();
    $this->actingAs(userWith('members.change_status'))->post("/members/{$member->id}/status", ['status' => 'active', 'effective_on' => '2026-12-25'])
        ->assertSessionHasErrors('status');

    $approver = userWith('members.approve');
    $this->actingAs($approver)->post("/members/{$member->id}/reject", ['effective_on' => '2026-12-25'])->assertSessionHasErrors('reason');
    $this->post("/members/{$member->id}/approve", ['effective_on' => '2026-12-25'])->assertSessionHasNoErrors();
    $this->post("/members/{$member->id}/approve", ['effective_on' => '2026-12-25'])->assertSessionHasErrors('status');

    expect($member->fresh())->status->toBe(MemberStatus::Active)->approved_by->toBe($approver->id);
});

test('only allowed status changes are possible', function (MemberStatus $from, MemberStatus $to) {
    $member = Member::factory()->status($from)->create();
    $response = $this->actingAs(superAdmin())->post("/members/{$member->id}/status", [
        'status' => $to->value, 'effective_on' => '2026-12-25', 'reason' => 'কারণ', 'hearing_note' => 'বক্তব্য',
    ]);

    $from !== MemberStatus::Pending && in_array($to, $from->next(), true)
        ? $response->assertSessionHasNoErrors()
        : $response->assertSessionHasErrors('status');
})->with(MemberStatus::cases())->with(MemberStatus::cases());

test('suspension needs a reason and what the member said', function () {
    $member = Member::factory()->create();
    $this->actingAs(superAdmin());
    $change = ['status' => 'suspended', 'effective_on' => '2026-12-20'];
    $this->post("/members/{$member->id}/status", $change)->assertSessionHasErrors('reason');
    $this->post("/members/{$member->id}/status", [...$change, 'reason' => 'কারণ'])->assertSessionHasErrors('hearing_note');
    $this->post("/members/{$member->id}/status", [...$change, 'reason' => 'কারণ', 'hearing_note' => 'বক্তব্য'])->assertSessionHasNoErrors();

    // Not in the future, and not before the last change.
    $this->post("/members/{$member->id}/status", ['status' => 'active', 'effective_on' => '2026-12-26'])->assertSessionHasErrors('effective_on');
    $this->post("/members/{$member->id}/status", ['status' => 'active', 'effective_on' => '2026-12-19'])->assertSessionHasErrors('effective_on');

    expect(AuditLog::query()->where('event', 'status_changed')->sole())->reason->toBe('কারণ')->new_values->toMatchArray(['status' => 'suspended']);
});

test('changing the type is kept in the history', function () {
    $member = Member::factory()->create();
    $silent = MemberType::query()->where('name_en', 'Silent Member')->sole();
    $this->actingAs(superAdmin())->post("/members/{$member->id}", memberInput(['member_type_id' => $silent->id]))->assertSessionHasNoErrors();

    expect($member->fresh()->member_type_id)->toBe($silent->id)->and($member->typeHistory()->sole()->to_type_id)->toBe($silent->id);
    $silent->update(['is_active' => false]);
    $this->post("/members/{$member->id}", memberInput(['member_type_id' => $silent->id]))->assertSessionHasNoErrors();
    $this->post('/members', memberInput(['member_type_id' => $silent->id]))->assertSessionHasErrors('member_type_id');
});

test('the list is searched by name, number and mobile, in Bangla digits too', function (string $search) {
    Member::factory()->create(['member_no' => 77, 'name_bn' => 'সালমা বেগম', 'name_en' => 'Salma Begum', 'mobile' => '01911111111']);
    Member::factory()->create(['member_no' => 8, 'name_bn' => 'অন্য কেউ', 'mobile' => '01822222222']);
    $this->actingAs(superAdmin())->get('/members?search='.urlencode($search))
        ->assertInertia(fn (Page $page) => $page->has('members.data', 1)->where('members.data.0.member_no', 77));
})->with(['সালমা', 'salma', '৭৭', '01911']);

test('a photo is made small and private', function () {
    $this->actingAs(superAdmin())->post('/members', memberInput(['photo' => UploadedFile::fake()->image('me.png', 1600, 1200)]))->assertSessionHasNoErrors();
    $member = Member::query()->sole();
    [$width, $height] = getimagesizefromstring((string) Storage::get((string) $member->photo_path));

    expect([$width, $height])->toBe([700, 525]);
    $this->get("/members/{$member->id}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs(User::factory()->create())->get("/members/{$member->id}/photo")->assertForbidden();
});

test('documents are private, belong to their member and disappear when deleted', function () {
    [$member, $other] = Member::factory()->count(2)->create();
    $this->actingAs(superAdmin())->post("/members/{$member->id}/documents", ['title' => 'NID', 'file' => UploadedFile::fake()->create('x.html', 5, 'text/html')])->assertSessionHasErrors('file');
    $this->post("/members/{$member->id}/documents", ['title' => 'NID', 'file' => UploadedFile::fake()->create('nid.pdf', 50, 'application/pdf')])->assertSessionHasNoErrors();
    $document = $member->documents()->sole();

    $this->get("/members/{$member->id}/documents/{$document->id}")->assertOk();
    $this->get("/members/{$other->id}/documents/{$document->id}")->assertNotFound();
    $this->delete("/members/{$member->id}/documents/{$document->id}")->assertSessionHasNoErrors();
    Storage::assertMissing($document->path);
    expect(AuditLog::query()->whereIn('event', ['document_added', 'document_deleted'])->count())->toBe(2);
});

test('the list is downloaded without NID numbers, and the download is logged', function (string $format) {
    $this->actingAs(superAdmin())->post('/members', memberInput(['nid' => '1234567890', 'name_en' => '=HYPERLINK("x")']));
    $content = $this->get("/members/export?format={$format}")->assertOk()->streamedContent();

    if ($format === 'csv') {
        expect($content)->toContain('রহিম উদ্দিন', "'=HYPERLINK")->not->toContain('1234567890');
    } else {
        expect(substr($content, 0, 2))->toBe('PK');
    }

    expect(AuditLog::query()->where('event', 'exported')->count())->toBe(1);
})->with(['csv', 'xlsx']);

test('a user can be linked to one member', function () {
    $member = Member::factory()->create();
    $input = ['name' => 'রহিম', 'mobile' => '01712345678', 'password' => 'long-password-1', 'roles' => [], 'member_id' => $member->id];
    $this->actingAs(superAdmin())->post('/users', $input)->assertSessionHasNoErrors();
    $this->post('/users', [...$input, 'mobile' => '01812345678'])->assertSessionHasErrors('member_id');
    expect($member->user()->sole()->name)->toBe('রহিম');
});
