<?php

use App\Enums\ImportStatus;
use App\Enums\MemberStatus;
use App\Models\FeeRate;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Member;
use App\Models\MembershipDue;
use App\Models\MemberType;
use App\Models\PaymentMethod;
use App\Services\Fees;
use App\Services\Settings;
use App\Support\Spreadsheet;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Page;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    $this->travelTo('2026-12-25 12:00:00');
    $this->actingAs(superAdmin());
});

const TITLES = "সদস্য নম্বর,নাম,মোবাইল,যোগদানের তারিখ,সদস্যের ধরন,অবস্থা,জাতীয় পরিচয়পত্র\n";

/** Upload a file, and check its rows by the columns that were recognised. */
function import(string $lines, array $defaults = []): ImportBatch
{
    test()->post('/imports/members', ['file' => UploadedFile::fake()->createWithContent('members.csv', TITLES.$lines)])->assertSessionHasNoErrors();
    $batch = ImportBatch::query()->latest('id')->firstOrFail();
    test()->put("/imports/members/{$batch->id}/mapping", [
        'mapping' => $batch->mapping, 'defaults' => ['member_type' => 'সাধারণ সদস্য', 'status' => 'active', 'joined_on' => null, ...$defaults],
    ])->assertSessionHasNoErrors();

    return $batch->fresh();
}

function row(ImportBatch $batch, int $number): ImportRow
{
    return $batch->rows()->where('row_no', $number)->sole();
}

test('old members come in with their numbers, dates and status', function () {
    $batch = import("৫,রহিম,১৭১২৩৪৫৬৭৮,০৫/০২/২০২০,সাইলেন্ট মেম্বার,পদত্যাগ,1234567890\n,করিম,,2021-03-04,,,\n");
    expect($batch->mapping)->toHaveCount(7)->and(Member::query()->count())->toBe(0);
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasNoErrors();

    $first = Member::query()->where('member_no', 5)->sole();
    expect($first)->mobile->toBe('01712345678')->status->toBe(MemberStatus::Resigned)->nid_encrypted->toBe('1234567890')
        ->and($first->joined_on->toDateString())->toBe('2020-02-05')
        ->and($first->type->name_en)->toBe('Silent Member')
        ->and($first->statusHistory()->sole()->effective_on->toDateString())->toBe('2020-02-05')
        ->and(Member::query()->where('member_no', 6)->sole())->name_bn->toBe('করিম')->status->toBe(MemberStatus::Active)
        ->and($batch->fresh()->status)->toBe(ImportStatus::Accepted);
});

test('nothing is imported until every problem is corrected or skipped', function () {
    $batch = import("1,রহিম,123,2020-01-01,,,\n2,,01712345678,2020-01-01,,,\n3,সালমা,,31/02/2020,,,\n");
    expect(row($batch, 2)->errors)->toHaveKey('mobile')->and(row($batch, 3)->errors)->toHaveKey('name_bn')->and(row($batch, 4)->errors)->toHaveKey('joined_on');
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasErrors('batch');

    $this->put("/imports/members/{$batch->id}/rows/".row($batch, 2)->id, ['values' => ['mobile' => '০১৮১২৩৪৫৬৭৮'], 'confirmed' => false])->assertSessionHasNoErrors();
    $this->post("/imports/members/{$batch->id}/rows/".row($batch, 3)->id.'/skip', [])->assertSessionHasErrors('reason');
    $this->post("/imports/members/{$batch->id}/rows/".row($batch, 3)->id.'/skip', ['reason' => 'নাম নেই'])->assertSessionHasNoErrors();
    $this->put("/imports/members/{$batch->id}/rows/".row($batch, 4)->id, ['values' => ['joined_on' => '28/02/2020'], 'confirmed' => false])->assertSessionHasNoErrors();
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasNoErrors();
    expect(Member::query()->pluck('member_no')->all())->toBe([1, 3]);
});

test('numbers and NIDs that are taken or repeated are errors', function () {
    Member::factory()->create(['member_no' => 9, 'nid_hash' => Member::hashNid('1111111111')]);
    $batch = import("9,ক,,2020-01-01,,,\n2,খ,,2020-01-01,,,2222222222\n২,গ,,2020-01-01,,,2222222222\n4,ঘ,,2020-01-01,,,1111111111\n");
    expect(row($batch, 2)->errors)->toHaveKey('member_no')
        ->and(row($batch, 3)->errors)->toHaveKeys(['member_no', 'nid'])->and(row($batch, 4)->errors)->toHaveKeys(['member_no', 'nid'])
        ->and(row($batch, 5)->errors)->toHaveKey('nid');
});

test('a probable duplicate waits for a person to decide', function () {
    Member::factory()->create(['name_bn' => 'রহিম', 'mobile' => '01712345678']);
    $batch = import("1,রহিম,01712345678,2020-01-01,,,\n");
    expect(row($batch, 2)->status->value)->toBe('duplicate');
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasErrors('batch');
    $this->put("/imports/members/{$batch->id}/rows/".row($batch, 2)->id, ['values' => [], 'confirmed' => true])->assertSessionHasNoErrors();
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasNoErrors();
    expect(Member::query()->count())->toBe(2);
});

test('the rows are checked again when accepting', function () {
    $batch = import("1,রহিম,,2020-01-01,,,\n");
    Member::factory()->create(['member_no' => 1]);
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasErrors('batch');
    expect(Member::query()->count())->toBe(1);
});

test('the same file cannot be imported twice, but it can after undoing', function () {
    $lines = "1,রহিম,,2020-01-01,,,\n";
    $batch = import($lines);
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasNoErrors();
    $this->post("/imports/members/{$batch->id}/accept")->assertSessionHasErrors('batch');
    $this->post('/imports/members', ['file' => UploadedFile::fake()->createWithContent('again.csv', TITLES.$lines)])->assertSessionHasErrors('file');
    $this->post("/imports/members/{$batch->id}/undo")->assertSessionHasNoErrors();
    expect(Member::query()->count())->toBe(0)->and($batch->fresh()->status)->toBe(ImportStatus::Reversed);
    $this->get('/members')->assertInertia(fn (Page $page) => $page->where('form.next_number', 2)); // A number is never given again.
    $this->post('/imports/members/'.import($lines)->id.'/accept')->assertSessionHasNoErrors();
});

test('an import is not undone when a member has other records', function () {
    $batch = import("1,রহিম,,2020-01-01,,,\n2,করিম,,2020-01-01,,,\n");
    $this->post("/imports/members/{$batch->id}/accept");
    $member = Member::query()->where('member_no', 2)->sole();
    $this->post('/advisors', ['member_id' => $member->id, 'designation' => 'উপদেষ্টা', 'started_on' => '2026-01-01']);
    $this->post("/imports/members/{$batch->id}/undo")->assertSessionHasErrors('batch');
    expect(Member::query()->count())->toBe(2);
});

test('an import can be undone after fees were charged, but not after one was paid', function () {
    app(Settings::class)->put(Settings::FEES, ['start_month' => '2026-12-01']);
    $rate = FeeRate::create(['member_type_id' => MemberType::query()->orderBy('id')->firstOrFail()->id, 'effective_from' => '2026-12-01', 'amount' => '100']);
    [$paid, $charged] = [import("1,রহিম,,2020-01-01,,,\n"), import("2,করিম,,2020-01-01,,,\n")];
    $this->post("/imports/members/{$paid->id}/accept")->assertSessionHasNoErrors();
    $this->post("/imports/members/{$charged->id}/accept")->assertSessionHasNoErrors();
    expect(app(Fees::class)->createDues())->toBe(2);
    $this->post('/fees/collection', [
        'transaction_date' => '2026-12-25', 'financial_account_id' => account()->id, 'payment_method_id' => PaymentMethod::query()->firstOrFail()->id, 'request_key' => (string) Str::uuid(),
        'payments' => [['member_id' => Member::query()->where('member_no', 1)->sole()->id, 'amount' => '100']],
    ])->assertSessionHasNoErrors();

    $this->post("/imports/members/{$charged->id}/undo")->assertSessionHasNoErrors();
    $this->post("/imports/members/{$paid->id}/undo")->assertSessionHasErrors('batch');
    expect(Member::query()->pluck('member_no')->all())->toBe([1])->and(MembershipDue::query()->sole()->fee_rate_id)->toBe($rate->id);
});

test('waiting rows are encrypted, and discarding removes them', function () {
    $batch = import("1,রহিম,,2020-01-01,,,9876543210\n");
    expect(json_encode(DB::table('import_rows')->get()))->not->toContain('9876543210');
    $this->delete("/imports/members/{$batch->id}")->assertSessionHasNoErrors();
    expect(ImportRow::query()->count())->toBe(0)->and($batch->fresh()->status)->toBe(ImportStatus::Discarded);
});

test('an Excel file is read, with its dates and numbers', function () {
    $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['Member No', 'Name', 'Mobile', 'Joining Date']));
    $writer->addRow(Row::fromValues([12, 'রহিম', 1712345678, '2020-02-05']));
    $writer->close();
    $rows = Spreadsheet::read(new UploadedFile($path, 'members.xlsx', test: true), 10);
    unlink($path);
    expect($rows)->toBe([1 => ['Member No', 'Name', 'Mobile', 'Joining Date'], 2 => ['12', 'রহিম', '1712345678', '2020-02-05']]);
});

test('a file that is not UTF-8 or has no rows is refused', function (string $content) {
    $this->post('/imports/members', ['file' => UploadedFile::fake()->createWithContent('members.csv', $content)])->assertSessionHasErrors('file');
})->with(["name\n\xC0\xC1\xFF\n", "name,mobile\n"]);

test('an Excel file that grows far too large when it is opened is refused', function () {
    $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
    $archive = new ZipArchive;
    $archive->open($path, ZipArchive::CREATE);
    $archive->addFromString('xl/worksheets/sheet1.xml', str_repeat('a', 31 * 1024 * 1024));
    $archive->close();
    $this->post('/imports/members', ['file' => new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true)])->assertSessionHasErrors('file');
    unlink($path);
    expect(ImportBatch::query()->count())->toBe(0);
});
