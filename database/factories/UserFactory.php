<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    protected static ?string $password = null;

    public function definition(): array
    {
        return [
            'username' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone' => fake()->phoneNumber(),
            'profile_picture' => 'https://i.pravatar.cc/300?img=' . fake()->numberBetween(1, 70),
            'location' => fake()->city(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function withReviews(int $count = 5): static
    {
        return $this->afterCreating(function (User $user) use ($count) {
            $reviewers = User::query()
                ->whereKeyNot($user->id)
                ->inRandomOrder()
                ->limit($count)
                ->get();

            foreach ($reviewers as $reviewer) {
                Review::factory()->create([
                    'reviewer_id' => $reviewer->id,
                    'reviewed_user_id' => $user->id,
                ]);
            }
        });
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}