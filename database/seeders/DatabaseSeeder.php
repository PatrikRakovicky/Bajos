<?php

namespace Database\Seeders;

use App\Models\Product;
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

        $testUser1 = User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@bajos.sk',
            'password' => bcrypt('admin'),
            'role' => 'admin',
        ]);

        $testUser2 = User::factory()->create([
            'username' => 'Fero',
            'email' => 'fero@bajos.sk',
            'password' => bcrypt('fero'),
        ]);

        $users = User::factory(9)->create();
        $allUsers = $users->prepend($testUser2)->prepend($testUser1);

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

        Product::factory(50)->create();
    }
}
