<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = collect(config('admin.accounts'))->filter(fn (array $account): bool => filled($account['email']));

        foreach ($accounts as $account) {
            $admin = User::query()->firstOrNew(['email' => $account['email']]);

            $admin->forceFill([
                'username' => $account['username'],
                'password' => $account['password'],
                'role' => 'admin',
                'email_verified_at' => $admin->email_verified_at ?? now(),
            ])->save();
        }
    }
}
