<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_can_log_in(): void
    {
        $user = User::factory()->create();

        Livewire::test('pages::login')
            ->set('email', $user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_is_blocked_after_five_wrong_passwords(): void
    {
        $user = User::factory()->create();
        $page = Livewire::test('pages::login')->set('email', $user->email);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $page->set('password', 'wrong')->call('login');
        }

        $page->set('password', 'password')->call('login')->assertHasErrors('email');
        $this->assertGuest();

        $this->travel(61)->seconds();

        $page->set('password', 'password')->call('login')->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }
}
