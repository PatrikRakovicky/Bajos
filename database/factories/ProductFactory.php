<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\File;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $category = Category::inRandomOrder()->first();

        $subcategory = $category?->subcategories()->inRandomOrder()->first();

        $name = fake()->words(3, true);

        return [
            'user_id' => User::inRandomOrder()->value('id') ?? User::factory(),
            'category_id' => $category?->id ?? Category::factory(),
            'subcategory_id' => $subcategory?->id,
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(6),
            'description' => fake()->paragraphs(2, true),
            'price' => fake()->randomFloat(2, 5, 2000),
            'status' => fake()->randomElement(['very_good', 'good', 'normal', 'bad', 'very_bad']),
            'images' => [
                Storage::disk('public')->putFile(
                    'products',
                    new File(fake()->image())
                ),
            ],
        ];
    }
}