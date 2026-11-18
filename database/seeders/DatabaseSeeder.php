<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use App\Models\User;
use App\Models\Review;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
        ]);

        $testUser = User::factory()->create([
            'username' => 'testuser',
            'email' => 'test@example.com',
        ]);

        $users = User::factory(9)->create();

        $allUsers = $users->prepend($testUser);

        foreach ($allUsers as $user) {
            $reviewers = $allUsers
                ->where('id', '!=', $user->id)
                ->shuffle()
                ->take(rand(2, 8));

            foreach ($reviewers as $reviewer) {
                Review::factory()->create([
                    'reviewer_id' => $reviewer->id,
                    'reviewed_user_id' => $user->id,
                ]);
            }
        }

        $electronics = Category::where('slug', 'elektronika')->firstOrFail();

        $phones = Subcategory::where('category_id', $electronics->id)
            ->where('slug', 'mobilne-telefony')
            ->firstOrFail();

        Product::create([
            'user_id' => $testUser->id,
            'category_id' => $electronics->id,
            'subcategory_id' => $phones->id,
            'name' => 'Poco X6 Pro',
            'slug' => 'poco-x6-pro',
            'description' => 'Mobilný telefón Poco X6 Pro, 16 GB RAM, 512 GB úložisko. Veľmi dobrý stav, plne funkčný.',
            'price' => 329.00,
            'status' => 'very_good',
            'images' => null,
        ]);

        Product::factory(49)->create();
    }
}