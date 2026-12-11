<?php

namespace Tests\Feature;

use App\Enums\SellerAccountState;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\EscrowService;
use App\Services\Payments\StripeGateway;
use Illuminate\Support\Str;
use Tests\FakeStripeGateway;

trait InteractsWithMarketplace
{
    protected function gateway(): FakeStripeGateway
    {
        return app(StripeGateway::class);
    }

    protected function escrow(): EscrowService
    {
        return app(EscrowService::class);
    }

    protected function seller(): User
    {
        return User::factory()->create([
            'stripe_account_id' => 'acct_'.Str::random(10),
            'stripe_account_state' => SellerAccountState::Active,
            'stripe_transfers_enabled' => true,
            'stripe_payouts_enabled' => true,
            'bank_last4' => '7541',
        ]);
    }

    protected function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    protected function product(?User $seller = null, string $price = '20.00'): Product
    {
        $category = Category::create(['category_name' => 'Elektronika', 'slug' => 'elektronika-'.Str::random(6)]);

        return Product::forceCreate([
            'user_id' => ($seller ?? $this->seller())->id,
            'category_id' => $category->id,
            'name' => 'Starý fotoaparát',
            'slug' => 'stary-fotoaparat-'.Str::random(6),
            'description' => 'Funkčný, s nabíjačkou.',
            'price' => $price,
            'status' => 'good',
            'images' => [],
        ]);
    }

    protected function paidOrder(?User $buyer = null, ?Product $product = null): Order
    {
        $order = $this->escrow()->startCheckout($buyer ?? User::factory()->create(), $product ?? $this->product());

        return $this->escrow()->syncCheckout($order);
    }

    protected function shippedOrder(): Order
    {
        $order = $this->paidOrder();

        return $this->escrow()->ship($order, $order->seller, 'SK123');
    }
}
