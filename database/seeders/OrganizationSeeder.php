<?php

namespace Database\Seeders;

use App\Models\ActivityType;
use App\Models\MemberType;
use App\Models\Position;
use Illuminate\Database\Seeder;

/** The lists a new installation starts with. A list that has anything in it is left alone. */
class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        if (MemberType::query()->doesntExist()) {
            foreach ([['সাধারণ সদস্য', 'General Member'], ['সাইলেন্ট মেম্বার', 'Silent Member']] as $order => [$bangla, $english]) {
                MemberType::create(['name_bn' => $bangla, 'name_en' => $english, 'sort_order' => $order + 1]);
            }
        }

        if (ActivityType::query()->doesntExist()) {
            $types = [
                ['ঈদ কার্যক্রম', 'Eid Activities'], ['রমজান কার্যক্রম', 'Ramadan Activities'], ['চিকিৎসা সহায়তা', 'Medical Assistance'], ['শিক্ষা সহায়তা', 'Education Support'],
                ['খাদ্য বিতরণ', 'Food Distribution'], ['জরুরি ত্রাণ', 'Emergency Relief'], ['সামাজিক অনুষ্ঠান', 'Social Events'], ['অন্যান্য', 'Other'],
            ];

            foreach ($types as $order => [$bangla, $english]) {
                ActivityType::create(['name_bn' => $bangla, 'name_en' => $english, 'sort_order' => $order + 1]);
            }
        }

        if (Position::query()->doesntExist()) {
            $positions = [
                ['সভাপতি', 'President', true], ['সাধারণ সম্পাদক', 'General Secretary', true], ['সাংগঠনিক সম্পাদক', 'Organizing Secretary', false],
                ['কোষাধ্যক্ষ', 'Treasurer', true], ['কার্যনির্বাহী সদস্য', 'Executive Member', false],
            ];

            foreach ($positions as $order => [$bangla, $english, $exclusive]) {
                Position::create(['name_bn' => $bangla, 'name_en' => $english, 'is_exclusive' => $exclusive, 'sort_order' => $order + 1]);
            }
        }
    }
}
