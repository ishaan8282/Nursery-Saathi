<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            SuperAdminSeeder::class,
            VarietiesSeeder::class,
        ]);

        if (app()->environment('local') && config('app.demo_seed_enabled')) {
            $this->call([
                DemoNurseriesSeeder::class,
                NurseryItemsSeeder::class,
            ]);
        }
    }
}
