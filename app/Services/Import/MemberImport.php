<?php

namespace App\Services\Import;

use App\Enums\Gender;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\MemberStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\User;
use App\Services\Audit;
use App\Services\Ledger;
use App\Services\MemberRegister;
use App\Support\Digits;
use App\Support\Nid;
use App\Support\Refuse;
use App\Support\Spreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Brings old member records in from a file (rules I1 to I6, I10 and I11). Nothing touches the register before accept(). */
class MemberImport
{
    public const KIND = 'members';

    private const LONGEST = 2000;

    public function __construct(private readonly MemberRegister $register) {}

    public function upload(UploadedFile $file): ImportBatch
    {
        $hash = (string) hash_file('sha256', $file->getPathname());
        Refuse::when(
            ImportBatch::query()->where('file_hash', $hash)->where('status', ImportStatus::Accepted)->exists(),
            'file', __('This file was imported before.'),
        );

        $rows = Spreadsheet::read($file, self::LONGEST);
        Refuse::when(count($rows) < 2, 'file', __('The file needs a row of column titles and at least one member.'));
        $first = array_key_first($rows);
        $headers = $rows[$first];
        unset($rows[$first]);

        return DB::transaction(function () use ($file, $hash, $rows, $headers): ImportBatch {
            $batch = ImportBatch::create([
                'kind' => self::KIND,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 200),
                'file_hash' => $hash,
                'headers' => $headers,
                'mapping' => MemberFields::guess($headers),
                'status' => ImportStatus::Uploaded,
                'row_count' => count($rows),
            ]);

            foreach ($rows as $number => $values) {
                $batch->rows()->create(['row_no' => $number, 'raw' => $values]);
            }

            $this->log('import_uploaded', $batch);

            return $batch;
        });
    }

    /**
     * Read the rows by these columns and check them. Corrections made before are lost.
     *
     * @param  array<string, int>  $mapping
     * @param  array<string, string|null>  $defaults
     */
    public function map(ImportBatch $batch, array $mapping, array $defaults): void
    {
        DB::transaction(function () use ($batch, $mapping, $defaults): void {
            $batch = $this->lockWaiting($batch->id);
            Refuse::when(! isset($mapping['name_bn']) && ! isset($mapping['name_en']), 'mapping', __('Choose the column with the names.'));
            $batch->update(['mapping' => $mapping, 'defaults' => $defaults, 'status' => ImportStatus::Checked]);
            $rows = $batch->rows()->orderBy('row_no')->get();

            foreach ($rows as $row) {
                $values = array_map(fn (int $column): ?string => $row->raw[$column] ?? null, $mapping);
                $row->fill(['cleaned' => MemberFields::clean($values, $defaults), 'is_confirmed' => false, 'skip_reason' => null, 'status' => null]);
            }

            $this->check($rows);
        });
    }

    /** @param  array<string, string|null>  $values */
    public function correct(ImportRow $row, array $values, bool $confirmed): void
    {
        $this->change($row, fn (ImportRow $row) => $row->fill([
            'cleaned' => MemberFields::clean([...$row->cleaned ?? [], ...$values], []),
            'is_confirmed' => $confirmed, 'skip_reason' => null, 'status' => null,
        ]));
    }

    public function skip(ImportRow $row, string $reason): void
    {
        $this->change($row, fn (ImportRow $row) => $row->fill(['status' => ImportRowStatus::Skipped, 'skip_reason' => $reason, 'errors' => null]));
    }

    public function accept(ImportBatch $batch, User $by): int
    {
        return DB::transaction(function () use ($batch, $by): int {
            $batch = $this->lockWaiting($batch->id);
            Refuse::when($batch->status !== ImportStatus::Checked, 'batch', __('Check the rows first.'));
            Refuse::when(
                ImportBatch::query()->where('file_hash', $batch->file_hash)->where('status', ImportStatus::Accepted)->exists(),
                'batch', __('This file was imported before.'),
            );

            // Again, because members may have been added since.
            $rows = $batch->rows()->orderBy('row_no')->get();
            $this->check($rows);
            $waiting = $rows->whereIn('status', [ImportRowStatus::Error, ImportRowStatus::Duplicate])->count();
            Refuse::when($waiting > 0, 'batch', __('Correct or skip the :count rows that have a problem first.', ['count' => Digits::show($waiting)]));

            $valid = $rows->where('status', ImportRowStatus::Valid);
            Refuse::when($valid->isEmpty(), 'batch', __('There is nothing to import.'));
            $types = MemberType::query()->get();

            // Rows with a number first, so the numbers given to the others come after them.
            foreach ($valid->sortBy(fn (ImportRow $row): array => [($row->cleaned['member_no'] ?? null) === null, $row->row_no]) as $row) {
                $values = $row->cleaned ?? [];
                $nid = $values['nid'] ?? null;
                $member = $this->register->add([
                    ...Arr::except($values, ['nid', 'member_type', 'status', 'member_no']),
                    'member_no' => $values['member_no'] === null ? null : (int) $values['member_no'],
                    'member_type_id' => MemberFields::typeId($values['member_type'], $types),
                    'nid_encrypted' => $nid,
                    'nid_hash' => $nid === null ? null : Member::hashNid($nid),
                    'import_batch_id' => $batch->id,
                ], MemberStatus::from((string) $values['status']), __('Imported from old records.'));

                $row->update(['status' => ImportRowStatus::Imported, 'record_type' => 'Member', 'record_id' => $member->id]);
            }

            $batch->update(['status' => ImportStatus::Accepted, 'accepted_by' => $by->id, 'accepted_at' => now()]);
            $this->log('import_accepted', $batch, ['imported' => $valid->count(), 'skipped' => $rows->count() - $valid->count()]);

            return $valid->count();
        });
    }

    /** Take the imported members out again, but only when nothing has been recorded about them since. */
    public function undo(ImportBatch $batch): int
    {
        // In the ledger's queue, so nobody takes a fee from these members meanwhile.
        return app(Ledger::class)->change(function () use ($batch): int {
            $batch = ImportBatch::query()->lockForUpdate()->findOrFail($batch->id);
            Refuse::when($batch->status !== ImportStatus::Accepted, 'batch', __('Only an accepted import can be undone.'));

            $members = Member::query()->where('import_batch_id', $batch->id)->orderBy('id')->lockForUpdate()
                ->withCount(['committeePlaces', 'advisoryAssignments', 'teamPlaces', 'documents', 'statusHistory', 'typeHistory', 'transactions', 'feeExemptions', 'meetingAttendances', 'activityPlaces',
                    'dues as decided_dues_count' => fn (Builder $dues) => $dues->where(fn (Builder $query) => $query->whereNotNull('waived_at')->orWhereHas('allocations'))])->with('user')->get();
            $used = $members->filter(fn (Member $member): bool => $member->committee_places_count > 0 || $member->advisory_assignments_count > 0
                || $member->team_places_count > 0 || $member->documents_count > 0 || $member->status_history_count > 1
                || $member->type_history_count > 1 || $member->user !== null
                || $member->transactions_count > 0 || $member->fee_exemptions_count > 0 || $member->meeting_attendances_count > 0 || $member->activity_places_count > 0 || $member->getAttribute('decided_dues_count') > 0);
            Refuse::when($used->isNotEmpty(), 'batch', __('These members have other records now, so the import cannot be undone: :names', [
                'names' => $used->take(5)->map(fn (Member $member): string => $member->auditLabel())->implode(', '),
            ]));

            foreach ($members as $member) {
                $member->dues()->delete();
                $member->statusHistory()->delete();
                $member->typeHistory()->delete();
                $member->delete();
            }

            $batch->rows()->where('status', ImportRowStatus::Imported)->update(['status' => ImportRowStatus::Valid, 'record_type' => null, 'record_id' => null]);
            $batch->update(['status' => ImportStatus::Reversed]);
            $this->log('import_undone', $batch, ['removed' => $members->count()]);

            return $members->count();
        });
    }

    public function discard(ImportBatch $batch): void
    {
        DB::transaction(function () use ($batch): void {
            $batch = $this->lockWaiting($batch->id);
            $batch->rows()->delete();
            $batch->update(['status' => ImportStatus::Discarded]);
            $this->log('import_discarded', $batch);
        });
    }

    /** @param  callable(ImportRow): mixed  $change */
    private function change(ImportRow $row, callable $change): void
    {
        DB::transaction(function () use ($row, $change): void {
            $batch = $this->lockWaiting($row->import_batch_id);
            Refuse::when($batch->status !== ImportStatus::Checked, 'batch', __('Check the rows first.'));
            $rows = $batch->rows()->orderBy('row_no')->get();
            $change($rows->findOrFail($row->id));
            $this->check($rows);
        });
    }

    /**
     * Check every row that is not skipped, against the register and against the other rows.
     *
     * @param  Collection<int, ImportRow>  $rows
     */
    private function check(Collection $rows): void
    {
        $types = MemberType::query()->get();
        $active = $rows->reject(fn (ImportRow $row): bool => $row->status === ImportRowStatus::Skipped);
        $keys = [];

        foreach ($active as $row) {
            foreach ($this->keys($row->cleaned ?? []) as $key) {
                $keys[$key] = ($keys[$key] ?? 0) + 1;
            }
        }

        $values = fn (string $field): array => $active->map(fn (ImportRow $row): ?string => $row->cleaned[$field] ?? null)->filter()->unique()->values()->all();
        $numbers = Member::query()->whereIn('member_no', array_filter($values('member_no'), ctype_digit(...)))->pluck('member_no', 'member_no');
        $nids = Member::query()->whereIn('nid_hash', array_map(Member::hashNid(...), $values('nid')))->pluck('member_no', 'nid_hash');
        $people = Member::query()->whereIn('mobile', $values('mobile'))->get(['name_bn', 'mobile', 'member_no'])
            ->mapWithKeys(fn (Member $member): array => ["{$member->name_bn}|{$member->mobile}" => $member->member_no]);

        foreach ($active as $row) {
            $clean = $row->cleaned ?? [];
            $errors = $this->errors($clean, $types);
            [$number, $nid, $person] = [$clean['member_no'] ?? null, $clean['nid'] ?? null, ($clean['name_bn'] ?? '').'|'.($clean['mobile'] ?? '')];

            if (! isset($errors['member_no']) && $number !== null) {
                match (true) {
                    $numbers->has((int) $number) => $errors['member_no'] = __('This member number is already in the register.'),
                    $keys['no|'.(int) $number] > 1 => $errors['member_no'] = __('This member number is more than once in the file.'),
                    default => null,
                };
            }

            if (! isset($errors['nid']) && $nid !== null) {
                match (true) {
                    $nids->has(Member::hashNid($nid)) => $errors['nid'] = __('This NID belongs to member :number.', ['number' => Digits::show($nids[Member::hashNid($nid)])]),
                    $keys["nid|{$nid}"] > 1 => $errors['nid'] = __('This NID is more than once in the file.'),
                    default => null,
                };
            }

            $status = $errors === [] ? ImportRowStatus::Valid : ImportRowStatus::Error;

            // The same name and mobile is probably the same person, but a person decides.
            if ($status === ImportRowStatus::Valid && ! $row->is_confirmed && ($clean['mobile'] ?? null) !== null) {
                if ($people->has($person)) {
                    [$status, $errors] = [ImportRowStatus::Duplicate, ['name_bn' => __('Member :number has the same name and mobile number.', ['number' => Digits::show($people[$person])])]];
                } elseif ($keys["person|{$person}"] > 1) {
                    [$status, $errors] = [ImportRowStatus::Duplicate, ['name_bn' => __('Another row has the same name and mobile number.')]];
                }
            }

            $row->fill(['status' => $status, 'errors' => $errors === [] ? null : $errors]);
        }

        $rows->each(fn (ImportRow $row) => $row->isDirty() ? $row->save() : null);
    }

    /**
     * @param  array<string, string|null>  $clean
     * @return list<string>
     */
    private function keys(array $clean): array
    {
        return array_keys(array_filter([
            'no|'.(int) ($clean['member_no'] ?? 0) => ($clean['member_no'] ?? null) !== null,
            'nid|'.($clean['nid'] ?? '') => ($clean['nid'] ?? null) !== null,
            'person|'.($clean['name_bn'] ?? '').'|'.($clean['mobile'] ?? '') => ($clean['mobile'] ?? null) !== null,
        ]));
    }

    /**
     * @param  array<string, string|null>  $clean
     * @param  Collection<int, MemberType>  $types
     * @return array<string, string>
     */
    private function errors(array $clean, Collection $types): array
    {
        $mobile = ['nullable', 'regex:/^01[3-9]\d{8}$/'];
        $validator = Validator::make($clean, [
            'member_no' => ['nullable', 'integer', 'min:1', 'max:4000000000'],
            'name_bn' => ['required', 'max:150'],
            'mobile' => $mobile, 'alt_mobile' => $mobile, 'emergency_mobile' => $mobile,
            'email' => ['nullable', 'email', 'max:190'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'joined_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'status' => ['required', Rule::enum(MemberStatus::class)],
            'member_type' => ['required'],
            'nid' => ['nullable', 'regex:'.Nid::PATTERN],
            'occupation' => ['nullable', 'max:100'],
            'notes' => ['nullable', 'max:2000'],
            ...array_fill_keys(['name_en', 'father_name', 'mother_name', 'emergency_name', ...self::addressFields()], ['nullable', 'max:150']),
        ], [
            ...array_fill_keys(['mobile.regex', 'alt_mobile.regex', 'emergency_mobile.regex'], __('Enter an 11-digit mobile number, such as 01712345678.')),
            'nid.regex' => __('An NID number has 10, 13 or 17 digits.'),
        ]);
        $errors = array_map(fn (array $messages): string => $messages[0], $validator->errors()->toArray());

        if (! isset($errors['member_type']) && MemberFields::typeId($clean['member_type'] ?? null, $types) === null) {
            $errors['member_type'] = __('There is no member type with this name.');
        }

        return $errors;
    }

    /** @return list<string> */
    public static function addressFields(): array
    {
        return [
            'present_village', 'present_post', 'present_thana', 'present_district',
            'permanent_village', 'permanent_post', 'permanent_thana', 'permanent_district',
        ];
    }

    private function lockWaiting(int $id): ImportBatch
    {
        $batch = ImportBatch::query()->lockForUpdate()->findOrFail($id);
        Refuse::when(! in_array($batch->status, [ImportStatus::Uploaded, ImportStatus::Checked], true), 'batch', __('This import is already finished.'));

        return $batch;
    }

    /** @param  array<string, int>|null  $result */
    private function log(string $event, ImportBatch $batch, ?array $result = null): void
    {
        Audit::write($event, 'imports', $batch, $batch->original_name, null, ['rows' => $batch->row_count, ...$result ?? []]);
    }
}
