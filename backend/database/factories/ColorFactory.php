<?php

namespace Database\Factories;

use App\Models\Color;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Color>
 */
class ColorFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * The name carries a number so it never clashes with a plain name a test picks itself, such as "Red".
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->colorName().' '.fake()->unique()->numerify('###'),
            'code' => fake()->unique()->bothify('C-###'),
            'hex_code' => strtoupper(fake()->hexColor()),
            'sort_order' => fake()->numberBetween(0, 100),
            'is_active' => true,
        ];
    }
}
