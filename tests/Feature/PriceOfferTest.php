<?php

namespace Tests\Feature;

use App\Enums\OfferStatus;
use App\Exceptions\EscrowException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\OfferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PriceOfferTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_buyer_offers_seller_accepts_and_checkout_charges_the_agreed_price(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');

        Livewire::actingAs($buyer)->test('chat')
            ->dispatch('chat-open', userId: $product->user_id, productId: $product->id)
            ->call('startOffer')
            ->set('offerAmount', '15,50')
            ->call('makeOffer')
            ->assertHasNoErrors();

        $offer = Message::sole();
        $this->assertSame(1550, $offer->offer_cents);
        $this->assertSame(OfferStatus::Pending, $offer->offer_status);

        Livewire::actingAs($product->user)->test('chat')
            ->set('open', true)
            ->call('openConversation', $offer->conversation_id)
            ->assertSee('Prijať')
            ->call('acceptOffer', $offer->id);

        $this->assertSame(OfferStatus::Accepted, $offer->fresh()->offer_status);

        $this->actingAs($buyer)->get(route('product.show', $product->slug))->assertSee('Predajca prijal tvoju ponuku');

        $order = $this->escrow()->startCheckout($buyer, $product);
        $this->assertSame(1550, $order->price_cents);
        $this->assertSame(1550 + $order->fee_cents, $order->total_cents);
    }

    public function test_seller_counter_offer_replaces_the_buyers_offer(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');
        $conversation = Conversation::between($buyer, $product->user);
        $offers = app(OfferService::class);

        $first = $offers->make($buyer, $conversation, $product, 1200);
        $counter = $offers->make($product->user, $conversation, $product, 1700);

        $this->assertSame(OfferStatus::Replaced, $first->fresh()->offer_status);
        $offers->accept($buyer, $counter);

        $this->assertSame(1700, $this->escrow()->startCheckout($buyer, $product)->price_cents);
    }

    public function test_offers_below_the_minimum_or_above_the_price_are_refused(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');

        $component = Livewire::actingAs($buyer)->test('chat')
            ->dispatch('chat-open', userId: $product->user_id, productId: $product->id)
            ->set('offerAmount', '5')
            ->call('makeOffer')
            ->assertHasErrors('offerAmount');

        $component->set('offerAmount', '25')->call('makeOffer')->assertHasErrors('offerAmount');

        $this->assertSame(0, Message::count());
    }

    public function test_seller_cannot_open_the_haggling_or_answer_their_own_offer(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product();
        $conversation = Conversation::between($buyer, $product->user);
        $offers = app(OfferService::class);

        try {
            $offers->make($product->user, $conversation, $product, 1500);
            $this->fail('A seller opened the haggling.');
        } catch (EscrowException) {
        }

        $offer = $offers->make($buyer, $conversation, $product, 1500);
        $this->expectException(EscrowException::class);
        $offers->accept($buyer, $offer);
    }

    public function test_accepted_offer_expires(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');
        $offers = app(OfferService::class);
        $offer = $offers->make($buyer, Conversation::between($buyer, $product->user), $product, 1500);
        $offers->accept($product->user, $offer);

        $this->travel(config('marketplace.offer_valid_hours') + 1)->hours();

        $this->assertSame(2000, $this->escrow()->startCheckout($buyer, $product)->price_cents);
    }

    public function test_someone_else_does_not_get_another_buyers_price(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');
        $offers = app(OfferService::class);
        $offers->accept($product->user, $offers->make($buyer, Conversation::between($buyer, $product->user), $product, 1500));

        $this->assertSame(2000, $this->escrow()->startCheckout(User::factory()->create(), $product)->price_cents);
    }
}
