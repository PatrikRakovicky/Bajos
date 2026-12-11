<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    private function configureAdmin(?string $email, ?string $password): void
    {
        config(['admin.accounts' => [['username' => 'Boss', 'email' => $email, 'password' => $password]]]);
    }

    public function test_production_seeding_creates_only_the_configured_admin(): void
    {
        $this->app['env'] = 'production';
        $this->configureAdmin('boss@example.com', 'a-long-password');

        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $admin = User::sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('boss@example.com', $admin->email);
        $this->assertTrue(Hash::check('a-long-password', $admin->password));
        $this->assertGreaterThan(0, Category::count());
    }

    public function test_seeding_again_updates_the_password_without_a_duplicate(): void
    {
        $this->configureAdmin('boss@example.com', 'first-password');
        $this->seed(AdminSeeder::class);

        $this->configureAdmin('boss@example.com', 'second-password');
        $this->seed(AdminSeeder::class);

        $this->assertTrue(Hash::check('second-password', User::sole()->password));
    }
}
