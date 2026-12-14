<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Variety;
use Illuminate\Database\Seeder;

class VarietiesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $createdByUserId = User::query()->where('role', 'super_admin')->value('id');
        $varieties = [
            'apple' => ['Super Chief', 'Scarlet Spur', 'Gala', 'Fuji', 'Red Chief', 'Oregon Spur', 'Golden Delicious', 'Granny Smith', 'Royal Delicious', 'Starkrimson'],
            'persimmon' => ['Fuyu', 'Hachiya', 'Jiro', 'Chocolate'],
            'plum' => ['Santa Rosa', 'Beauty', 'Methley', 'Black Amber', 'Satsuma'],
            'apricot' => ['Moorpark', 'New Castle', 'Tilton', 'Royal', 'Shakarpara'],
            'pear' => ['Bartlett', 'Conference', 'Patharnakh'],
            'cherry' => ['Stella', 'Bing', 'Lapins'],
        ];

        foreach ($varieties as $fruitType => $names) {
            foreach ($names as $name) {
                $variety = Variety::withTrashed()->firstOrCreate(
                    ['fruit_type' => $fruitType, 'slug' => str($name)->slug()->toString()],
                    ['name' => $name, 'created_by_user_id' => $createdByUserId, 'is_active' => true],
                );

                if ($variety->trashed()) {
                    $variety->restore();
                }
            }
        }
    }
}
