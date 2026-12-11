<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Exceptions\EscrowException;
use App\Models\User;
use App\Notifications\OrderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EscrowFlowTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    public function test_checkout_reserves_the_product_and_snapshots_the_price_and_fee(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product(price: '20.00');

        $order = $this->escrow()->startCheckout($buyer, $product);

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(2000, $order->price_cents);
        $this->assertSame(170, $order->fee_cents);
        $this->assertSame(2170, $order->total_cents);
        $this->assertSame(2000, $order->seller_amount_cents);
        $this->assertNotNull($order->checkout_url);
        $this->assertTrue($order->checkout_expires_at->isFuture());
        $this->assertTrue($order->is($product->reservingOrder()));
    }

    public function test_buyer_pays_the_protection_fee_and_seller_gets_the_full_price(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product(price: '2.00'));

        $this->assertSame(80, $order->fee_cents);
        $this->assertSame(280, $order->total_cents);
        $this->assertSame(200, $order->seller_amount_cents);
    }

    public function test_same_buyer_gets_their_open_checkout_back(): void
    {
        $buyer = User::factory()->create();
        $product = $this->product();

        $first = $this->escrow()->startCheckout($buyer, $product);
        $second = $this->escrow()->startCheckout($buyer, $product);

        $this->assertTrue($first->is($second));
    }

    public function test_another_buyer_cannot_check_out_a_reserved_product(): void
    {
        $product = $this->product();
        $this->escrow()->startCheckout(User::factory()->create(), $product);

        $this->expectExceptionObject(new EscrowException('Tento inzerát práve niekto kupuje. Skús to o pár minút.'));

        $this->escrow()->startCheckout(User::factory()->create(), $product);
    }

    public function test_reservation_lapses_when_the_checkout_expires(): void
    {
        $product = $this->product();
        $abandoned = $this->escrow()->startCheckout(User::factory()->create(), $product);

        $this->travel(31)->minutes();

        $order = $this->escrow()->startCheckout(User::factory()->create(), $product);

        $this->assertFalse($order->is($abandoned));
    }

    public function test_buyer_cannot_buy_their_own_listing(): void
    {
        $seller = $this->seller();

        $this->expectExceptionObject(new EscrowException('Nemôžeš kúpiť vlastný inzerát.'));

        $this->escrow()->startCheckout($seller, $this->product($seller));
    }

    public function test_buyer_can_buy_from_a_seller_who_has_not_activated_their_balance(): void
    {
        $seller = User::factory()->create();

        $order = $this->paidOrder(product: $this->product($seller));

        $this->assertSame(OrderStatus::Paid, $order->status);
    }

    public function test_seller_must_activate_their_balance_before_shipping(): void
    {
        $seller = User::factory()->create();
        $order = $this->paidOrder(product: $this->product($seller));

        $this->expectExceptionObject(new EscrowException('Pred odoslaním si aktivuj peňaženku, aby sme ti mohli poslať peniaze.'));

        $this->escrow()->ship($order, $seller);
    }

    public function test_unactivated_seller_who_never_ships_gets_the_order_cancelled(): void
    {
        $order = $this->paidOrder(product: $this->product(User::factory()->create()));

        $this->travel(6)->days();
        $this->artisan('orders:process-deadlines')->assertSuccessful();

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->status);
        $this->assertSame([$order->id], $this->gateway()->refunds);
    }

    public function test_sold_listing_cannot_be_bought_again(): void
    {
        $order = $this->paidOrder();

        $this->expectExceptionObject(new EscrowException('Tento inzerát je už predaný.'));

        $this->escrow()->startCheckout(User::factory()->create(), $order->product);
    }

    public function test_paid_checkout_marks_the_order_paid_and_the_product_sold_once(): void
    {
        Notification::fake();
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());

        $this->escrow()->syncCheckout($order);
        $order = $this->escrow()->syncCheckout($order->fresh());

        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertNotNull($order->stripe_payment_intent_id);
        $this->assertNotNull($order->stripe_charge_id);
        $this->assertNull($order->checkout_url);
        $this->assertTrue($order->product->fresh()->isSold());
        Notification::assertSentToTimes($order->seller, OrderNotification::class, 1);
    }

    public function test_expired_checkout_marks_the_order_expired_without_selling(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());
        $this->gateway()->checkoutStatus = 'expired';

        $order = $this->escrow()->syncCheckout($order);

        $this->assertSame(OrderStatus::Expired, $order->status);
        $this->assertFalse($order->product->fresh()->isSold());
    }

    public function test_open_checkout_stays_pending(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());
        $this->gateway()->checkoutStatus = 'open';

        $this->assertSame(OrderStatus::Pending, $this->escrow()->syncCheckout($order)->status);
    }

    public function test_confirming_delivery_transfers_the_sellers_share(): void
    {
        $order = $this->shippedOrder();

        $order = $this->escrow()->confirm($order, $order->buyer);

        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame('tr_fake_'.$order->id, $order->stripe_transfer_id);
        $this->assertSame([$order->id], $this->gateway()->transfers);
    }

    public function test_failed_transfer_keeps_the_order_releasing_and_tells_admins(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $order = $this->shippedOrder();
        $this->gateway()->failTransfers = true;

        $order = $this->escrow()->confirm($order, $order->buyer);

        $this->assertSame(OrderStatus::Releasing, $order->status);
        $this->assertSame('Fake transfer failure', $order->payout_error);
        Notification::assertSentTo($admin, OrderNotification::class, fn (OrderNotification $n) => $n->kind === 'payout_failed');
    }

    public function test_retrying_a_failed_payout_completes_the_order(): void
    {
        $order = $this->shippedOrder();
        $this->gateway()->failTransfers = true;
        $order = $this->escrow()->confirm($order, $order->buyer);
        $this->gateway()->failTransfers = false;

        $order = $this->escrow()->retryPayout($order, $this->admin());

        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNull($order->payout_error);
    }

    public function test_only_the_seller_can_ship(): void
    {
        $order = $this->paidOrder();

        $this->expectExceptionObject(new EscrowException('Objednávku môže odoslať iba predajca.'));

        $this->escrow()->ship($order, $order->buyer);
    }

    public function test_only_the_buyer_can_confirm(): void
    {
        $order = $this->shippedOrder();

        $this->expectExceptionObject(new EscrowException('Doručenie môže potvrdiť iba kupujúci.'));

        $this->escrow()->confirm($order, $order->seller);
    }

    public function test_confirming_twice_transfers_once(): void
    {
        $order = $this->shippedOrder();
        $this->escrow()->confirm($order, $order->buyer);

        try {
            $this->escrow()->confirm($order, $order->buyer);
        } catch (EscrowException) {
        }

        $this->assertSame([$order->id], $this->gateway()->transfers);
    }

    public function test_seller_cancelling_refunds_the_buyer_and_relists_the_product(): void
    {
        $order = $this->paidOrder();

        $order = $this->escrow()->cancel($order, $order->seller);

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame('re_fake_'.$order->id, $order->stripe_refund_id);
        $this->assertFalse($order->product->fresh()->isSold());
    }

    public function test_buyer_cannot_cancel_while_the_seller_still_has_time(): void
    {
        $order = $this->paidOrder();

        $this->expectExceptionObject(new EscrowException('Predajca ešte stíha odoslať. Zrušiť môžeš po uplynutí lehoty.'));

        $this->escrow()->cancel($order, $order->buyer);
    }

    public function test_buyer_can_cancel_once_the_ship_deadline_passed(): void
    {
        $order = $this->paidOrder();
        $this->travel(6)->days();

        $this->assertSame(OrderStatus::Cancelled, $this->escrow()->cancel($order, $order->buyer)->status);
    }

    public function test_failed_refund_leaves_the_order_unchanged(): void
    {
        $order = $this->paidOrder();
        $this->gateway()->failRefunds = true;

        try {
            $this->escrow()->cancel($order, $order->seller);
            $this->fail('Expected EscrowException');
        } catch (EscrowException) {
        }

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
        $this->assertTrue($order->product->fresh()->isSold());
    }

    public function test_dispute_stops_the_auto_release(): void
    {
        $order = $this->shippedOrder();

        $order = $this->escrow()->dispute($order, $order->buyer, 'Prišiel rozbitý objektív.');

        $this->assertSame(OrderStatus::Disputed, $order->status);
        $this->assertNull($order->auto_release_at);
    }

    public function test_admin_resolving_for_the_buyer_refunds_them(): void
    {
        $order = $this->shippedOrder();
        $order = $this->escrow()->dispute($order, $order->buyer, 'Prišiel rozbitý objektív.');

        $order = $this->escrow()->resolve($order, $this->admin(), refundBuyer: true, note: 'Fotky potvrdzujú poškodenie.');

        $this->assertSame(OrderStatus::Refunded, $order->status);
        $this->assertSame([$order->id], $this->gateway()->refunds);
        $this->assertSame([], $this->gateway()->transfers);
    }

    public function test_admin_resolving_for_the_seller_pays_them(): void
    {
        $order = $this->shippedOrder();
        $order = $this->escrow()->dispute($order, $order->buyer, 'Prišiel rozbitý objektív.');

        $order = $this->escrow()->resolve($order, $this->admin(), refundBuyer: false, note: 'Poškodenie vzniklo u kupujúceho.');

        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertSame('Poškodenie vzniklo u kupujúceho.', $order->resolution_note);
        $this->assertSame([], $this->gateway()->refunds);
    }

    public function test_non_admin_cannot_resolve_a_dispute(): void
    {
        $order = $this->shippedOrder();
        $order = $this->escrow()->dispute($order, $order->buyer, 'Prišiel rozbitý objektív.');

        $this->expectExceptionObject(new EscrowException('Spor môže rozhodnúť iba admin.'));

        $this->escrow()->resolve($order, $order->seller, refundBuyer: false, note: 'Chcem peniaze.');
    }

    public function test_chargeback_freezes_an_order_whose_money_has_not_left(): void
    {
        $order = $this->shippedOrder();

        $this->escrow()->chargebackOpened($order->stripe_charge_id);

        $this->assertSame(OrderStatus::Disputed, $order->fresh()->status);
    }

    public function test_scheduler_releases_silent_orders_and_cancels_unshipped_ones(): void
    {
        $shipped = $this->shippedOrder();
        $unshipped = $this->paidOrder();

        $this->travel(11)->days();
        $this->artisan('orders:process-deadlines')->assertSuccessful();

        $this->assertSame(OrderStatus::Completed, $shipped->fresh()->status);
        $this->assertSame(OrderStatus::Cancelled, $unshipped->fresh()->status);
    }

    public function test_scheduler_closes_abandoned_checkouts(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());
        $this->gateway()->checkoutStatus = 'open';

        $this->travel(40)->minutes();
        $this->artisan('orders:process-deadlines')->assertSuccessful();

        $this->assertSame([$order->stripe_checkout_session_id], $this->gateway()->expiredSessions);
    }
}
