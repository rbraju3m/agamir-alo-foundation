<?php

namespace Database\Seeders;

use App\Services\Owner;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, OrganizationSeeder::class, FinanceSeeder::class]);
        Owner::ensure();
    }
}
