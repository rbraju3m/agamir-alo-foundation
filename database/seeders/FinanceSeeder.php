<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Fund;
use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

/** The lists finance starts with. A list that has anything in it is left alone. */
class FinanceSeeder extends Seeder
{
    public function run(): void
    {
        if (Fund::query()->doesntExist()) {
            Fund::create(['name_bn' => 'সাধারণ তহবিল', 'name_en' => 'General Fund', 'system_key' => Fund::GENERAL, 'sort_order' => 1]);
            Fund::create(['name_bn' => 'যাকাত তহবিল', 'name_en' => 'Zakat Fund', 'is_restricted' => true, 'sort_order' => 2]);
        }

        if (PaymentMethod::query()->doesntExist()) {
            $methods = [
                ['নগদ টাকা', 'Cash'], ['ব্যাংক ট্রান্সফার', 'Bank Transfer'], ['বিকাশ', 'bKash'], ['নগদ (মোবাইল)', 'Nagad'],
                ['রকেট', 'Rocket'], ['অন্যান্য মোবাইল ব্যাংকিং', 'Other Mobile Banking'], ['অন্যান্য', 'Other'],
            ];

            foreach ($methods as $order => [$bangla, $english]) {
                PaymentMethod::create(['name_bn' => $bangla, 'name_en' => $english, 'sort_order' => $order + 1]);
            }
        }

        if (Category::query()->doesntExist()) {
            $categories = [
                'income' => [
                    ['মাসিক সদস্য চাঁদা', 'Monthly Membership Fee', Category::MEMBERSHIP_FEE], ['এককালীন সদস্য অনুদান', 'One-Time Membership Contribution'],
                    ['সাধারণ অনুদান', 'General Donation'], ['বিশেষ অনুদান', 'Special Donation'], ['অন্যান্য আয়', 'Other Income'],
                ],
                'expense' => [
                    ['গরিব ও অসহায়দের সহায়তা', 'Poor and Needy Assistance'], ['চিকিৎসা সহায়তা', 'Medical Assistance'], ['ঈদ সহায়তা', 'Eid Assistance'],
                    ['রমজানের কার্যক্রম', 'Ramadan Activities'], ['শিক্ষা সহায়তা', 'Education Support'], ['খাদ্য বিতরণ', 'Food Distribution'],
                    ['জরুরি ত্রাণ', 'Emergency Relief'], ['সামাজিক অনুষ্ঠান', 'Social Events'], ['যাতায়াত', 'Transportation'],
                    ['অফিস খরচ', 'Office Expenses'], ['অন্যান্য ব্যয়', 'Other Expenses'],
                ],
            ];

            foreach ($categories as $type => $names) {
                foreach ($names as $order => $name) {
                    Category::create(['type' => $type, 'name_bn' => $name[0], 'name_en' => $name[1], 'system_key' => $name[2] ?? null, 'sort_order' => $order + 1]);
                }
            }
        }
    }
}
