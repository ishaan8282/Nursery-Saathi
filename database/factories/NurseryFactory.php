<?php

namespace Database\Factories;

use App\Models\Nursery;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Nursery>
 */
class NurseryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Nursery',
            'slug' => fake()->unique()->slug(),
            'phone' => fake()->numerify('9#########'),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
