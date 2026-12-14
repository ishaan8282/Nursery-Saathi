<?php

namespace Database\Seeders;

use App\Enums\AccountRole;
use App\Models\Nursery;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoNurseriesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local') || ! config('app.demo_seed_enabled')) {
            $this->command?->warn('Demo nursery seeding is disabled outside local mode or without SEED_DEMO_DATA=true.');

            return;
        }

        $password = config('app.demo_manager_password');

        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set DEMO_MANAGER_PASSWORD before seeding the demo nursery accounts.');
        }

        $nurseries = [
            ['Kumaon Fruit Nursery', 'demo-kumaon-fruit-nursery', 'Nainital, Uttarakhand', 'Aarav Sharma'],
            ['Him Valley Plants', 'demo-him-valley-plants', 'Shimla, Himachal Pradesh', 'Meera Thakur'],
            ['Kashmir Orchard Nursery', 'demo-kashmir-orchard', 'Srinagar, Jammu and Kashmir', 'Ayaan Mir'],
            ['Pahadi Fruit Plants', 'demo-pahadi-fruit-plants', 'Solan, Himachal Pradesh', 'Kavya Rana'],
            ['Green Hills Nursery', 'demo-green-hills-nursery', 'Almora, Uttarakhand', 'Rohan Bisht'],
            ['Valley Budwood Centre', 'demo-valley-budwood-centre', 'Anantnag, Jammu and Kashmir', 'Sana Bhat'],
            ['Mountain Roots Nursery', 'demo-mountain-roots-nursery', 'Mandi, Himachal Pradesh', 'Dev Rawat'],
            ['Apple Blossom Nursery', 'demo-apple-blossom-nursery', 'Kullu, Himachal Pradesh', 'Ira Negi'],
            ['Orchard Care Plants', 'demo-orchard-care-plants', 'Pithoragarh, Uttarakhand', 'Kabir Joshi'],
            ['Himalayan Harvest Nursery', 'demo-himalayan-harvest-nursery', 'Kupwara, Jammu and Kashmir', 'Zoya Lone'],
        ];

        foreach ($nurseries as $index => [$name, $slug, $address, $ownerName]) {
            $nursery = Nursery::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'phone' => '98'.str_pad((string) ($index + 1), 8, '0', STR_PAD_LEFT),
                    'address' => $address,
                    'is_active' => true,
                ],
            );

            if ($nursery->trashed()) {
                $nursery->restore();
            }

            $manager = User::withTrashed()->updateOrCreate(
                ['email' => sprintf('owner%02d@nurserysaathi.test', $index + 1)],
                [
                    'nursery_id' => $nursery->id,
                    'name' => $ownerName,
                    'password' => $password,
                    'role' => AccountRole::Manager,
                    'is_active' => true,
                ],
            );

            if ($manager->trashed()) {
                $manager->restore();
            }
        }

        $this->command?->info('Seeded 10 demo nurseries and 10 manager accounts.');
    }
}
