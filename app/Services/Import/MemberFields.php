<?php

namespace App\Services\Import;

use App\Enums\Gender;
use App\Enums\MemberStatus;
use App\Models\MemberType;
use App\Support\Digits;
use App\Support\Nid;
use DateTimeImmutable;

/** What a file of members can hold, how its columns are recognised and how its values are cleaned. */
class MemberFields
{
    /** Each field with the column titles it is recognised by, in small letters without spaces and marks. */
    private const TITLES = [
        'member_no' => ['memberno', 'memberid', 'membernumber', 'id', 'সদস্যনম্বর', 'সদস্যনং', 'সদস্যআইডি', 'আইডি'],
        'name_bn' => ['namebn', 'namebangla', 'banglaname', 'name', 'membername', 'fullname', 'নাম', 'সদস্যেরনাম', 'নামবাংলা'],
        'name_en' => ['nameen', 'nameenglish', 'englishname', 'নামইংরেজি', 'ইংরেজিনাম'],
        'father_name' => ['fathername', 'fathersname', 'father', 'পিতারনাম', 'পিতা', 'বাবারনাম'],
        'mother_name' => ['mothername', 'mothersname', 'mother', 'মাতারনাম', 'মাতা', 'মায়েরনাম'],
        'date_of_birth' => ['dateofbirth', 'dob', 'birthdate', 'জন্মতারিখ'],
        'gender' => ['gender', 'sex', 'লিঙ্গ'],
        'mobile' => ['mobile', 'mobileno', 'mobilenumber', 'phone', 'phoneno', 'মোবাইল', 'মোবাইলনম্বর', 'মোবাইলনং', 'ফোন'],
        'alt_mobile' => ['altmobile', 'alternativemobile', 'alternativemobilenumber', 'বিকল্পমোবাইল', 'বিকল্পমোবাইলনম্বর'],
        'email' => ['email', 'emailaddress', 'ইমেইল'],
        'present_village' => ['presentaddress', 'presentvillage', 'address', 'village', 'ঠিকানা', 'বর্তমানঠিকানা', 'গ্রাম'],
        'present_post' => ['presentpost', 'postoffice', 'post', 'ডাকঘর'],
        'present_thana' => ['presentthana', 'thana', 'upazila', 'থানা', 'উপজেলা'],
        'present_district' => ['presentdistrict', 'district', 'জেলা'],
        'permanent_village' => ['permanentaddress', 'permanentvillage', 'স্থায়ীঠিকানা', 'স্থায়ীগ্রাম'],
        'permanent_post' => ['permanentpost', 'স্থায়ীডাকঘর'],
        'permanent_thana' => ['permanentthana', 'স্থায়ীথানা', 'স্থায়ীউপজেলা'],
        'permanent_district' => ['permanentdistrict', 'স্থায়ীজেলা'],
        'nid' => ['nid', 'nidno', 'nidnumber', 'nationalid', 'এনআইডি', 'এনআইডিনম্বর', 'জাতীয়পরিচয়পত্র', 'জাতীয়পরিচয়পত্রনম্বর'],
        'occupation' => ['occupation', 'profession', 'পেশা'],
        'emergency_name' => ['emergencycontact', 'emergencyname', 'জরুরিযোগাযোগ'],
        'emergency_mobile' => ['emergencymobile', 'emergencyphone', 'জরুরিমোবাইল', 'জরুরিফোন'],
        'joined_on' => ['joiningdate', 'joined', 'joindate', 'dateofjoining', 'যোগদানেরতারিখ', 'যোগদান', 'ভর্তিরতারিখ'],
        'member_type' => ['membertype', 'type', 'সদস্যেরধরন', 'ধরন'],
        'status' => ['status', 'memberstatus', 'অবস্থা'],
        'notes' => ['notes', 'note', 'remarks', 'মন্তব্য', 'নোট'],
    ];

    private const STATUSES = [
        'সক্রিয়' => 'active', 'নিষ্ক্রিয়' => 'inactive', 'স্থগিত' => 'suspended', 'পদত্যাগ' => 'resigned', 'পদত্যাগী' => 'resigned',
        'অপেক্ষমাণ' => 'pending', 'মৃত' => 'deceased', 'প্রয়াত' => 'deceased',
    ];

    private const GENDERS = ['পুরুষ' => 'male', 'm' => 'male', 'মহিলা' => 'female', 'নারী' => 'female', 'f' => 'female', 'অন্যান্য' => 'other'];

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::TITLES);
    }

    /**
     * Guess which column holds which field.
     *
     * @param  list<string>  $headers
     * @return array<string, int>
     */
    public static function guess(array $headers): array
    {
        $mapping = [];

        foreach ($headers as $column => $header) {
            foreach (self::TITLES as $field => $titles) {
                if (! isset($mapping[$field]) && in_array(self::key($header), array_map(self::key(...), $titles), true)) {
                    $mapping[$field] = $column;

                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * Bring typed values to one form. What cannot be understood stays as it is, for the check to name.
     *
     * @param  array<string, string|null>  $values
     * @param  array<string, string|null>  $defaults
     * @return array<string, string|null>
     */
    public static function clean(array $values, array $defaults): array
    {
        $clean = [];

        foreach (self::names() as $field) {
            $value = trim((string) ($values[$field] ?? ''));
            $clean[$field] = $value === '' ? ($defaults[$field] ?? null) : $value;
        }

        $clean['name_bn'] ??= $clean['name_en'];
        $clean['member_no'] = $clean['member_no'] === null ? null : Digits::toLatin($clean['member_no']);
        $clean['nid'] = Nid::clean($clean['nid']);
        $clean['email'] = $clean['email'] === null ? null : mb_strtolower($clean['email']);

        foreach (['mobile', 'alt_mobile', 'emergency_mobile'] as $field) {
            $number = Digits::mobile($clean[$field]);
            // Excel drops the first zero of a number.
            $clean[$field] = $number !== null && preg_match('/^1[3-9]\d{8}$/', $number) === 1 ? "0{$number}" : $number;
        }

        foreach (['date_of_birth', 'joined_on'] as $field) {
            $clean[$field] = $clean[$field] === null ? null : (self::date($clean[$field]) ?? $clean[$field]);
        }

        $clean['gender'] = self::word($clean['gender'], self::GENDERS, array_column(Gender::cases(), 'value'));
        $clean['status'] = self::word($clean['status'], self::STATUSES, array_column(MemberStatus::cases(), 'value'));

        return $clean;
    }

    /** The id of a type by its Bangla or English name.
     * @param  iterable<MemberType>  $types
     */
    public static function typeId(?string $name, iterable $types): ?int
    {
        foreach ($types as $type) {
            $names = array_map(self::key(...), array_filter([$type->name_bn, $type->name_en]));

            if ($name !== null && (in_array(self::key($name), $names, true) || in_array(self::key("{$name} member"), $names, true))) {
                return $type->id;
            }
        }

        return null;
    }

    /** Day first, as people write it in Bangladesh, or year first. */
    private static function date(string $typed): ?string
    {
        $typed = Digits::toLatin($typed);

        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!Y/m/d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $typed);
            $problems = DateTimeImmutable::getLastErrors();

            if ($date !== false && ($problems === false || $problems['warning_count'] === 0) && (int) $date->format('Y') >= 1900) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $bangla
     * @param  list<string>  $known
     */
    private static function word(?string $typed, array $bangla, array $known): ?string
    {
        if ($typed === null || in_array(mb_strtolower($typed), $known, true)) {
            return $typed === null ? null : mb_strtolower($typed);
        }

        foreach ($bangla as $word => $value) {
            if (self::key($word) === self::key($typed)) {
                return $value;
            }
        }

        return $typed;
    }

    /** Bangla letters such as য় can be written in two ways, so both are brought to one. */
    private static function key(string $text): string
    {
        $text = normalizer_normalize($text, \Normalizer::FORM_C) ?: $text;

        return preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower($text)) ?? '';
    }
}
