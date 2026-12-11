<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->create([
            'username' => 'Fero',
            'email' => 'fero@bajos.sk',
            'password' => 'fero',
        ]);

        User::factory(9)->create();

        $allUsers = User::all();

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
