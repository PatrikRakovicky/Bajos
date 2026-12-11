<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_profile_shows_rating_reviews_and_listings(): void
    {
        $seller = $this->seller();
        $product = $this->product($seller);
        $reviewer = User::factory()->create(['username' => 'Spokojný Kupujúci']);
        Review::create(['reviewer_id' => $reviewer->id, 'reviewed_user_id' => $seller->id, 'rating' => 4, 'comment' => 'Všetko prišlo rýchlo.']);

        $this->get(route('user.show', $seller))
            ->assertOk()
            ->assertSee($seller->username)
            ->assertSee('4,0')
            ->assertSee('Všetko prišlo rýchlo.')
            ->assertSee('Spokojný Kupujúci')
            ->assertSee($product->name);
    }

    public function test_avatar_url_works_for_uploads_links_and_initials(): void
    {
        $this->assertNull(User::factory()->create()->avatar_url);
        $this->assertSame(asset('storage/profile-pictures/a.jpg'), User::factory()->make(['profile_picture' => 'profile-pictures/a.jpg'])->avatar_url);
        $this->assertSame('https://example.com/a.jpg', User::factory()->make(['profile_picture' => 'https://example.com/a.jpg'])->avatar_url);
    }

    public function test_sold_listings_are_not_shown(): void
    {
        $product = $this->product();
        $product->forceFill(['sold_at' => now()])->save();

        $this->get(route('user.show', $product->user))->assertOk()->assertDontSee($product->name)->assertSee('1 predaných');
    }

    public function test_buyer_of_a_completed_order_reviews_the_seller(): void
    {
        $order = $this->shippedOrder();
        $this->escrow()->confirm($order, $order->buyer);

        Livewire::actingAs($order->buyer)->test('pages::user.show', ['user' => $order->seller])
            ->set('rating', 5)
            ->set('comment', 'Super predajca!')
            ->call('saveReview')
            ->assertHasNoErrors();

        $this->assertSame(5, $order->seller->reviewsReceived()->sole()->rating);
    }

    public function test_strangers_cannot_review(): void
    {
        $seller = $this->seller();

        Livewire::actingAs(User::factory()->create())->test('pages::user.show', ['user' => $seller])
            ->assertDontSee('Ohodnoť')
            ->set('rating', 1)
            ->set('comment', 'Nikdy som nič nekúpil.')
            ->call('saveReview')
            ->assertForbidden();

        $this->assertSame(0, Review::count());
    }
}
