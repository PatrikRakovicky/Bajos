<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class StripeWebhookTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    public function test_unsigned_request_is_rejected(): void
    {
        $this->postJson(route('stripe.webhook'), ['type' => 'checkout.session.completed'], ['Stripe-Signature' => 't=1,v1=forged'])
            ->assertStatus(400);
    }

    public function test_event_signed_by_the_connect_endpoint_is_accepted(): void
    {
        config(['services.stripe.webhook_secrets' => ['whsec_platform', 'whsec_test']]);

        $this->sendEvent('customer.created', ['id' => 'cus_1', 'object' => 'customer'])->assertOk();
    }

    public function test_completed_checkout_marks_the_order_paid(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());

        $this->sendEvent('checkout.session.completed', ['id' => $order->stripe_checkout_session_id, 'object' => 'checkout.session'])
            ->assertOk();

        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_expired_checkout_marks_the_order_expired(): void
    {
        $order = $this->escrow()->startCheckout(User::factory()->create(), $this->product());
        $this->gateway()->checkoutStatus = 'expired';

        $this->sendEvent('checkout.session.expired', ['id' => $order->stripe_checkout_session_id, 'object' => 'checkout.session'])
            ->assertOk();

        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
    }

    public function test_chargeback_freezes_the_order(): void
    {
        $order = $this->paidOrder();

        $this->sendEvent('charge.dispute.created', ['id' => 'dp_1', 'object' => 'dispute', 'charge' => $order->stripe_charge_id])
            ->assertOk();

        $this->assertSame(OrderStatus::Disputed, $order->fresh()->status);
    }

    public function test_account_update_refreshes_the_sellers_payout_status(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_123', 'stripe_transfers_enabled' => false]);

        $this->sendEvent('account.updated', ['id' => 'acct_123', 'object' => 'account'])->assertOk();

        $this->assertTrue($seller->fresh()->hasActiveBalance());
        $this->assertSame('balance_active', $seller->notifications()->sole()->data['kind']);
    }

    public function test_unknown_event_is_acknowledged(): void
    {
        $this->sendEvent('customer.created', ['id' => 'cus_1', 'object' => 'customer'])->assertOk();
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function sendEvent(string $type, array $object): TestResponse
    {
        $payload = json_encode([
            'id' => 'evt_test',
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => $object],
        ]);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

        return $this->call('POST', route('stripe.webhook'), server: [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload);
    }
}
