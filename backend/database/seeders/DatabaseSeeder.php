<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with synthetic foundation data only.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            FoundationSeeder::class,
        ]);
    }
}
