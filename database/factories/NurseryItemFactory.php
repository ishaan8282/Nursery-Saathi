<?php

namespace Database\Factories;

use App\Models\Nursery;
use App\Models\NurseryItem;
use App\Models\Variety;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NurseryItem>
 */
class NurseryItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nursery_id' => Nursery::factory(),
            'variety_id' => Variety::factory(),
            'type' => 'plant',
            'age_from' => 1,
            'age_to' => 1,
            'price' => 100,
            'stock' => fake()->numberBetween(5, 100),
            'is_active' => true,
        ];
    }
}
