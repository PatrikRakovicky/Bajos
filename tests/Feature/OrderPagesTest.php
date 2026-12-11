<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderPagesTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_buy_button_sends_the_buyer_to_checkout(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product();

        $component = Livewire::actingAs($buyer)->test('pages::product.show', ['product' => $product])->call('checkout');

        $order = $product->orders()->sole();
        $component->assertRedirect($order->checkout_url);
    }

    public function test_product_page_shows_the_buyer_protection_fee(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('product.show', $this->product(price: '20.00')))
            ->assertOk()
            ->assertSee('Ochrana kupujúceho')
            ->assertSee('Kúpiť za 21,70 €');
    }

    public function test_seller_with_a_sale_is_asked_to_activate_their_balance(): void
    {
        $seller = User::factory()->create();
        $order = $this->paidOrder(product: $this->product($seller));

        $this->actingAs($seller)->get(route('orders.show', $order))->assertOk()->assertSee('Aktivovať peňaženku')->assertDontSee('Odoslal som to');
        $this->actingAs($seller)->get(route('wallet'))->assertOk()->assertSee('Máš predaj! Aktivuj si peňaženku');
    }

    public function test_returning_from_checkout_confirms_the_payment(): void
    {
        $order = $this->escrow()->startCheckout($buyer = User::factory()->create(), $this->product());

        $this->actingAs($buyer)
            ->get(route('orders.show', $order).'?checkout=success')
            ->assertOk()
            ->assertSee('Platba prijatá');

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_buyer_and_seller_see_the_order_page(): void
    {
        $order = $this->shippedOrder();

        $this->actingAs($order->buyer)->get(route('orders.show', $order))->assertOk()->assertSee('Prišiel ti tovar?');
        $this->actingAs($order->seller)->get(route('orders.show', $order))->assertOk()->assertSee('Tovar je na ceste');
    }

    public function test_stranger_cannot_see_an_order(): void
    {
        $order = $this->paidOrder();

        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertNotFound();
    }

    public function test_seller_cannot_see_an_unpaid_order(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());

        $this->actingAs($order->seller)->get(route('orders.show', $order))->assertNotFound();
    }

    public function test_buyer_confirms_delivery_from_the_order_page(): void
    {
        $order = $this->shippedOrder();

        Livewire::actingAs($order->buyer)->test('pages::orders.show', ['order' => $order])->call('confirm');

        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
    }

    public function test_seller_cannot_confirm_delivery_from_the_order_page(): void
    {
        $order = $this->shippedOrder();

        Livewire::actingAs($order->seller)->test('pages::orders.show', ['order' => $order])->call('confirm');

        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
    }

    public function test_balance_page_shows_the_balance_and_sales(): void
    {
        $order = $this->shippedOrder();

        $this->actingAs($order->seller)->get(route('wallet'))->assertOk()->assertSee('Dostupné na výber')->assertSee('IBAN •••• 7541')->assertSee($order->number);
    }

    public function test_seller_withdraws_their_balance(): void
    {
        $order = $this->shippedOrder();
        $this->escrow()->confirm($order, $order->buyer);

        Livewire::actingAs($order->seller)->test('pages::wallet')->call('withdraw')->assertDispatched('wirekit-toast');

        $this->assertSame(0, $this->gateway()->balances[$order->seller->stripe_account_id]);
        $this->assertSame($order->seller_amount_cents, $this->gateway()->payouts[0]->amountCents);
    }

    public function test_withdrawing_an_empty_balance_is_refused(): void
    {
        $seller = $this->seller();

        Livewire::actingAs($seller)->test('pages::wallet')->call('withdraw');

        $this->assertSame([], $this->gateway()->payouts);
    }

    public function test_orders_list_hides_unpaid_orders_from_the_seller(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());

        $this->actingAs($order->seller)->get(route('orders.index', ['tab' => 'sales']))->assertOk()->assertDontSee($order->number);
    }

    public function test_admin_sees_open_disputes_and_stuck_payouts(): void
    {
        $disputed = $this->shippedOrder();
        $this->escrow()->dispute($disputed, $disputed->buyer, 'Prišiel rozbitý objektív.');

        $stuck = $this->shippedOrder();
        $this->gateway()->failTransfers = true;
        $this->escrow()->confirm($stuck, $stuck->buyer);

        $this->actingAs($this->admin())
            ->get(route('admin.disputes'))
            ->assertOk()
            ->assertSee('Prišiel rozbitý objektív.')
            ->assertSee('Zaseknuté výplaty')
            ->assertSee($stuck->number);
    }
}
