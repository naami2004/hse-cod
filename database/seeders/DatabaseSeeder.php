<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Every seeder is idempotent, so this can
     * be run again on an existing installation without duplicating rows.
     */
    public function run(): void
    {
        $this->call([
            SiteSeeder::class,
            DepartmentSeeder::class,
            LocationSeeder::class,
            CodTypeSeeder::class,
            CodStatusSeeder::class,
            AppSettingSeeder::class,
            AdGroupRoleSeeder::class,
            LocalAdminSeeder::class,
        ]);
    }
}
