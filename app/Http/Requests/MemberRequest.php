<?php

namespace App\Http\Requests;

use App\Enums\Ability;
use App\Enums\Gender;
use App\Models\Member;
use App\Services\Import\MemberImport;
use App\Support\Digits;
use App\Support\Nid;
use App\Support\Refuse;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Adding or changing a member. The route checks the permission. */
class MemberRequest extends FormRequest
{
    private const MOBILES = ['mobile', 'alt_mobile', 'emergency_mobile'];

    protected function prepareForValidation(): void
    {
        $email = mb_strtolower(trim($this->string('email')->toString()));
        $number = Digits::toLatin(trim($this->string('member_no')->toString()));
        $clean = ['email' => $email === '' ? null : $email, 'member_no' => $number === '' ? null : $number, 'nid' => Nid::clean($this->string('nid')->toString())];

        foreach (self::MOBILES as $field) {
            $clean[$field] = Digits::mobile($this->string($field)->toString());
        }

        $this->merge($clean);
    }

    /** @return array<string, list<ValidationRule|string|object>> */
    public function rules(): array
    {
        $member = $this->member();
        $mobile = ['nullable', 'regex:/^01[3-9]\d{8}$/'];
        $line = ['nullable', 'string', 'max:150'];

        return [
            // Given once. An empty one gets the next number.
            'member_no' => $member === null ? ['nullable', 'integer', 'min:1', 'max:4000000000', 'unique:members,member_no'] : ['exclude'],
            'name_bn' => ['required', 'string', 'max:150'],
            'name_en' => $line, 'father_name' => $line, 'mother_name' => $line, 'emergency_name' => $line,
            ...array_fill_keys(MemberImport::addressFields(), $line),
            ...array_fill_keys(self::MOBILES, $mobile),
            'email' => ['nullable', 'email', 'max:190'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'occupation' => ['nullable', 'string', 'max:100'],
            'joined_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'member_type_id' => ['required', 'integer', Rule::exists('member_types', 'id')
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $member->member_type_id ?? 0))],
            'notes' => ['nullable', 'string', 'max:2000'],
            'nid' => $this->maySeeNid() ? ['nullable', 'regex:'.Nid::PATTERN] : ['exclude'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'],
            'remove_photo' => ['boolean'],
            'confirm_duplicate' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $mobile = __('Enter an 11-digit mobile number, such as 01712345678.');

        return [
            ...array_fill_keys(array_map(fn (string $field): string => "{$field}.regex", self::MOBILES), $mobile),
            'nid.regex' => __('An NID number has 10, 13 or 17 digits.'),
        ];
    }

    /**
     * What to save, without the photo. Refuses an NID that belongs to someone else, and asks about a probable duplicate.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        $details = $this->safe()->except(['nid', 'photo', 'remove_photo', 'confirm_duplicate']);
        $others = Member::query()->whereKeyNot($this->member()->id ?? 0);

        if ($this->maySeeNid()) {
            $nid = $this->validated('nid');
            $hash = $nid === null ? null : Member::hashNid($nid);
            $owner = $hash === null ? null : (clone $others)->where('nid_hash', $hash)->first();
            Refuse::when($owner !== null, 'nid', __('This NID belongs to member :number.', ['number' => Digits::show($owner->member_no ?? '')]));

            // Encrypting gives another result each time, so an unchanged number is left alone.
            if ($hash !== $this->member()?->nid_hash) {
                $details = [...$details, 'nid_encrypted' => $nid, 'nid_hash' => $hash];
            }
        }

        if ($this->member() === null && ! $this->boolean('confirm_duplicate') && $details['mobile'] !== null) {
            $twin = $others->where('name_bn', $details['name_bn'])->where('mobile', $details['mobile'])->first();
            Refuse::when($twin !== null, 'confirm_duplicate', __('Member :number has the same name and mobile number.', ['number' => Digits::show($twin->member_no ?? '')]));
        }

        return $details;
    }

    private function maySeeNid(): bool
    {
        return $this->user()?->can(Ability::MembersSensitive->value) ?? false;
    }

    private function member(): ?Member
    {
        $member = $this->route('member');

        return $member instanceof Member ? $member : null;
    }
}
