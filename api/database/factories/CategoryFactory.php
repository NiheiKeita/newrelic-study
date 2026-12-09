<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            // name には unique 制約があるため、複数件作っても重複しないよう連番を付ける
            'name' => 'カテゴリ'.fake()->unique()->numberBetween(1, 1_000_000),
        ];
    }
}
