<?php

namespace Database\Seeders;

use App\Enums\BuiltInRole;
use App\Enums\MemberStatus;
use App\Enums\TeamRole;
use App\Enums\TransactionType;
use App\Models\Beneficiary;
use App\Models\Category;
use App\Models\Committee;
use App\Models\FeeRate;
use App\Models\FinancialAccount;
use App\Models\Fund;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\PaymentMethod;
use App\Models\Position;
use App\Models\Team;
use App\Models\User;
use App\Services\Advisors;
use App\Services\Committees;
use App\Services\Fees;
use App\Services\MemberRegister;
use App\Services\Settings;
use App\Services\Teams;
use App\Services\Transactions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Made-up people and money for the pictures of the user guide. Only scripts/guide-pictures.mjs runs it. It empties the
 * database first, so it refuses every database but the one of the tests, whatever the settings say.
 */
class GuideSeeder extends Seeder
{
    private const DATABASE = 'agamir_alo_test';

    public const PASSWORD = 'password1';

    public function run(): void
    {
        if (app()->isProduction() || DB::connection()->getDatabaseName() !== self::DATABASE) {
            throw new RuntimeException('GuideSeeder empties the database, so it runs only on '.self::DATABASE.'.');
        }

        Artisan::call('migrate:fresh', ['--force' => true]);
        $this->call([RoleSeeder::class, OrganizationSeeder::class, FinanceSeeder::class]);

        $manager = $this->user($this->text('সালমা বেগম', 'Salma Begum'), '01700000001', BuiltInRole::SuperAdmin);
        $accountant = $this->user($this->text('হাসান মাহমুদ', 'Hasan Mahmud'), '01700000002', BuiltInRole::Accountant);
        $this->user($this->text('রাশেদা আক্তার', 'Rasheda Akter'), '01700000003', BuiltInRole::Approver);
        Auth::login($manager);

        $start = today()->subMonths(3)->startOfMonth()->toDateString();
        $settings = app(Settings::class);
        $settings->put(Settings::ORGANIZATION, ['mobile' => '01700000000', 'address_bn' => 'ঢাকা', 'address_en' => 'Dhaka']);
        $settings->put(Settings::FEES, ['start_month' => $start]);

        $members = $this->members($start);
        app(Fees::class)->createDues();
        $this->money($start, $members, $manager, $accountant);
        $this->organization($members);
    }

    private function text(string $bangla, string $english): string
    {
        return app()->getLocale() === 'en' ? $english : $bangla;
    }

    private function user(string $name, string $mobile, BuiltInRole $role): User
    {
        return User::factory()->create([
            'name' => $name, 'mobile' => $mobile, 'email' => "{$mobile}@example.org", 'password' => self::PASSWORD, 'locale' => app()->getLocale(),
        ])->assignRole($role->value);
    }

    /** @return list<Member> */
    private function members(string $start): array
    {
        $type = MemberType::query()->orderBy('id')->firstOrFail()->id;
        FeeRate::create(['member_type_id' => $type, 'effective_from' => $start, 'amount' => '200']);
        $names = [
            ['আব্দুল করিম', 'Abdul Karim'], ['রহিমা খাতুন', 'Rahima Khatun'], ['শফিকুল ইসলাম', 'Shafiqul Islam'],
            ['নুরুল হক', 'Nurul Haque'], ['ফাতেমা আক্তার', 'Fatema Akter'], ['জাহিদ হাসান', 'Zahid Hasan'],
        ];
        $members = [];

        foreach ($names as $index => [$bangla, $english]) {
            $members[] = app(MemberRegister::class)->add([
                'name_bn' => $bangla, 'name_en' => $english, 'father_name' => $this->text('আব্দুর রহমান', 'Abdur Rahman'),
                'mobile' => '0170000001'.$index, 'member_type_id' => $type,
                'joined_on' => $index === 5 ? today()->toDateString() : today()->subYears(2)->toDateString(),
            ], $index === 5 ? MemberStatus::Pending : MemberStatus::Active);
        }

        return $members;
    }

    /** @param  list<Member>  $members */
    private function money(string $start, array $members, User $manager, User $accountant): void
    {
        $fund = Fund::query()->where('system_key', Fund::GENERAL)->sole()->id;
        $accounts = [];

        foreach ([['হাতে নগদ', 'Cash in hand', 'cash', '8000'], ['ব্যাংক হিসাব', 'Bank account', 'bank', '25000'], ['বিকাশ হিসাব', 'bKash account', 'mobile', '5000']] as [$bangla, $english, $type, $amount]) {
            $account = FinancialAccount::create(['name_bn' => $bangla, 'name_en' => $english, 'type' => $type, 'opened_on' => $start]);
            $account->openings()->create(['fund_id' => $fund, 'amount' => $amount]);
            $accounts[] = $account->id;
        }

        $method = PaymentMethod::query()->orderBy('sort_order')->firstOrFail()->id;
        $today = ['transaction_date' => today()->toDateString(), 'financial_account_id' => $accounts[0], 'payment_method_id' => $method];
        app(Fees::class)->collect([['member_id' => $members[0]->id, 'amount' => '800', 'reference_no' => null]], $today, (string) Str::uuid(), $manager);

        $write = fn (TransactionType $type, string $category, string $amount, string $party, User $by) => app(Transactions::class)->draft($type, [
            ...$today, 'fund_id' => $fund, 'amount' => $amount, 'party_name' => $party,
            'category_id' => Category::query()->where('name_en', $category)->sole()->id,
        ], (string) Str::uuid(), $by);

        app(Transactions::class)->post($write(TransactionType::Income, 'General Donation', '2000', $this->text('মাহবুব আলম', 'Mahbub Alam'), $manager), $manager);

        // Written by someone else, so that the manager may approve it.
        Auth::login($accountant);
        $expense = $write(TransactionType::Expense, 'Medical Assistance', '1500', $this->text('সেবা ফার্মেসি', 'Seba Pharmacy'), $accountant);
        app(Transactions::class)->submit($expense, $accountant);
        Auth::login($manager);

        Beneficiary::create(['name' => $this->text('করিমন বিবি', 'Kariman Bibi'), 'mobile' => '01700000020', 'address' => $this->text('সাভার, ঢাকা', 'Savar, Dhaka')]);
    }

    /** @param  list<Member>  $members */
    private function organization(array $members): void
    {
        $day = today()->startOfYear()->toDateString();
        $committee = Committee::create([
            'name_bn' => 'কার্যনির্বাহী পরিষদ', 'name_en' => 'Executive Committee', 'type' => 'executive', 'status' => 'draft',
            'starts_on' => $day, 'ends_on' => today()->addYear()->endOfYear()->toDateString(),
        ]);

        foreach (Position::query()->orderBy('sort_order')->limit(3)->get() as $index => $position) {
            app(Committees::class)->assign($committee, $members[$index], ['position_id' => $position->id, 'started_on' => $day]);
        }

        app(Advisors::class)->assign($members[4], ['designation' => $this->text('উপদেষ্টা', 'Advisor'), 'started_on' => $day]);

        $team = Team::create(['name_bn' => 'ত্রাণ দল', 'name_en' => 'Relief Team', 'size' => 5, 'formed_on' => $day, 'status' => 'forming']);
        app(Teams::class)->assign($team, $members[3], TeamRole::Leader, $day);
        app(Teams::class)->assign($team, $members[4], TeamRole::Member, $day);
    }
}
