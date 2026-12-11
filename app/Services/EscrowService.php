<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\EscrowException;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\OrderNotification;
use App\Services\Payments\CheckoutState;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\StripeGateway;
use Illuminate\Support\Facades\DB;
use Throwable;

class EscrowService
{
    public function __construct(
        private readonly StripeGateway $gateway,
        private readonly OfferService $offers,
    ) {}

    public function startCheckout(User $buyer, Product $product): Order
    {
        return DB::transaction(function () use ($buyer, $product): Order {
            /** @var Product $product */
            $product = Product::query()->with('user')->lockForUpdate()->findOrFail($product->getKey());

            $this->ensure(! $product->isSold(), 'Tento inzerát je už predaný.');
            $this->ensure((int) $product->user_id !== (int) $buyer->id, 'Nemôžeš kúpiť vlastný inzerát.');
            $this->ensure($product->priceCents() >= 50, 'Tento inzerát nemá platnú cenu.');

            if ($reserving = $product->reservingOrder()) {
                $this->ensure($reserving->isBuyer($buyer), 'Tento inzerát práve niekto kupuje. Skús to o pár minút.');

                return $reserving;
            }

            $pricing = $this->pricingFor($this->offers->acceptedOfferFor($buyer, $product)?->offer_cents ?? $product->priceCents());

            $order = Order::create([
                'product_id' => $product->id,
                'buyer_id' => $buyer->id,
                'seller_id' => $product->user_id,
                'status' => OrderStatus::Pending,
                'product_name' => $product->name,
                'price_cents' => $pricing['price'],
                'fee_cents' => $pricing['fee'],
                'seller_amount_cents' => $pricing['seller_amount'],
                'total_cents' => $pricing['total'],
                'currency' => config('marketplace.currency'),
            ]);

            try {
                $session = $this->gateway->createCheckout(
                    $order,
                    $buyer,
                    route('orders.show', $order).'?checkout=success&session_id={CHECKOUT_SESSION_ID}',
                    route('product.show', $product).'?checkout=cancelled',
                );
            } catch (PaymentGatewayException $e) {
                report($e);

                throw new EscrowException('Platobnú bránu sa nepodarilo otvoriť. Nič sa neúčtovalo, skús to znova.');
            }

            $order->update([
                'stripe_checkout_session_id' => $session->id,
                'checkout_url' => $session->url,
                'checkout_expires_at' => $session->expiresAt,
            ]);

            return $order;
        });
    }

    public function syncCheckout(Order $order): Order
    {
        if ($order->status !== OrderStatus::Pending || blank($order->stripe_checkout_session_id)) {
            return $order;
        }

        $state = $this->gateway->retrieveCheckout($order->stripe_checkout_session_id);

        if ($state->isPaid()) {
            return $this->markPaid($order, $state);
        }

        if ($state->isExpired()) {
            return $this->markExpired($order);
        }

        return $order;
    }

    public function expireAbandonedCheckout(Order $order): Order
    {
        $order = $this->syncCheckout($order);

        if ($order->status === OrderStatus::Pending && $order->checkout_expires_at?->isPast()) {
            $this->gateway->expireCheckout($order->stripe_checkout_session_id);

            $order = $this->syncCheckout($order);
        }

        return $order;
    }

    public function ship(Order $order, User $seller, ?string $trackingCode = null): Order
    {
        return $this->locked($order, function (Order $order) use ($seller, $trackingCode): Order {
            $this->ensure($order->isSeller($seller), 'Objednávku môže odoslať iba predajca.');
            $this->ensure($seller->fresh()->hasActiveBalance(), 'Pred odoslaním si aktivuj peňaženku, aby sme ti mohli poslať peniaze.');
            $this->ensure($order->canShip(), 'Túto objednávku sa teraz nedá odoslať.');

            $order->update([
                'status' => OrderStatus::Shipped,
                'tracking_code' => filled($trackingCode) ? trim($trackingCode) : null,
                'shipped_at' => now(),
                'auto_release_at' => now()->addDays((int) config('marketplace.auto_release_days')),
            ]);

            $this->notify($order->buyer_id, 'purchase_shipped', 'Nákup', $order,
                'Tvoj tovar bol odoslaný',
                "{$order->product_name}: keď ho dostaneš, skontroluj ho a potvrď doručenie.");

            return $order;
        });
    }

    public function confirm(Order $order, User $buyer): Order
    {
        return $this->locked($order, function (Order $order) use ($buyer): Order {
            $this->ensure($order->isBuyer($buyer), 'Doručenie môže potvrdiť iba kupujúci.');
            $this->ensure($order->canConfirm(), 'Túto objednávku sa teraz nedá potvrdiť.');

            return $this->release($order, 'Kupujúci potvrdil, že je všetko v poriadku.');
        });
    }

    public function autoRelease(Order $order): Order
    {
        return $this->locked($order, function (Order $order): Order {
            if (! $order->canConfirm() || $order->auto_release_at?->isFuture() !== false) {
                return $order;
            }

            $this->notify($order->buyer_id, 'purchase_completed', 'Nákup', $order,
                'Objednávka bola uzavretá',
                "{$order->product_name}: nepotvrdil si doručenie včas, peniaze preto dostane predajca.");

            return $this->release($order, 'Uvoľnené automaticky, kupujúci včas nereagoval.');
        });
    }

    public function retryPayout(Order $order, ?User $admin = null): Order
    {
        return $this->locked($order, function (Order $order) use ($admin): Order {
            $this->ensure($admin === null || $admin->isAdmin(), 'Výplatu môže zopakovať iba admin.');
            $this->ensure($order->status === OrderStatus::Releasing, 'Táto objednávka nečaká na výplatu.');

            return $this->attemptPayout($order);
        });
    }

    public function cancel(Order $order, User $actor): Order
    {
        return $this->locked($order, function (Order $order) use ($actor): Order {
            $this->ensure($order->isBuyer($actor) || $order->isSeller($actor), 'Táto objednávka sa ťa netýka.');
            $this->ensure($order->canCancel(), 'Túto objednávku už nie je možné zrušiť.');
            $this->ensure(
                $order->isSeller($actor) || $order->isShipOverdue(),
                'Predajca ešte stíha odoslať. Zrušiť môžeš po uplynutí lehoty.',
            );

            $bySeller = $order->isSeller($actor);
            $order = $this->refundBuyer($order, OrderStatus::Cancelled, 'cancelled_at',
                $bySeller ? 'Zrušil predajca.' : 'Zrušil kupujúci, predajca neodoslal včas.');

            if ($bySeller) {
                $this->notify($order->buyer_id, 'purchase_cancelled', 'Nákup', $order,
                    'Objednávka bola zrušená',
                    "{$order->product_name}: predajca ju zrušil, peniaze ti vraciame na kartu.");
            } else {
                $this->notify($order->seller_id, 'sale_cancelled', 'Predaj', $order,
                    'Objednávka bola zrušená',
                    "{$order->product_name}: kupujúci ju zrušil, lebo si neodoslal včas. Inzerát je znova v ponuke.");
            }

            return $order;
        });
    }

    public function autoCancel(Order $order): Order
    {
        return $this->locked($order, function (Order $order): Order {
            if (! $order->isShipOverdue()) {
                return $order;
            }

            $order = $this->refundBuyer($order, OrderStatus::Cancelled, 'cancelled_at', 'Predajca neodoslal včas.');

            $this->notify($order->buyer_id, 'purchase_cancelled', 'Nákup', $order,
                'Objednávka bola zrušená',
                "{$order->product_name}: predajca neodoslal včas, peniaze ti vraciame na kartu.");
            $this->notify($order->seller_id, 'sale_cancelled', 'Predaj', $order,
                'Objednávka bola zrušená',
                "{$order->product_name}: neodoslal si včas, preto sme objednávku zrušili. Inzerát je znova v ponuke.");

            return $order;
        });
    }

    public function dispute(Order $order, User $buyer, string $reason): Order
    {
        return $this->locked($order, function (Order $order) use ($buyer, $reason): Order {
            $this->ensure($order->isBuyer($buyer), 'Problém môže nahlásiť iba kupujúci.');
            $this->ensure($order->canDispute(), 'Problém môžeš nahlásiť iba kým je zásielka na ceste.');
            $this->ensure(mb_strlen(trim($reason)) >= 10, 'Opíš problém aspoň niekoľkými slovami.');

            return $this->freeze($order, trim($reason));
        });
    }

    public function chargebackOpened(string $chargeId): void
    {
        $order = Order::query()->where('stripe_charge_id', $chargeId)->first();

        if (! $order) {
            return;
        }

        $this->locked($order, function (Order $order): Order {
            if (in_array($order->status, [OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Releasing], true)) {
                return $this->freeze($order, 'Kupujúci otvoril reklamáciu platby u svojej banky (chargeback).');
            }

            $this->notifyAdmins('chargeback_opened', $order, 'Chargeback na objednávke',
                "{$order->number} · {$order->product_name}: banka kupujúceho reklamuje platbu. Vyrieš to v Stripe.");

            return $order;
        });
    }

    public function resolve(Order $order, User $admin, bool $refundBuyer, string $note): Order
    {
        return $this->locked($order, function (Order $order) use ($admin, $refundBuyer, $note): Order {
            $this->ensure($admin->isAdmin(), 'Spor môže rozhodnúť iba admin.');
            $this->ensure($order->status === OrderStatus::Disputed, 'Táto objednávka nie je v spore.');
            $this->ensure(mb_strlen(trim($note)) >= 5, 'Napíš krátku poznámku k rozhodnutiu.');

            $order->forceFill(['resolution_note' => trim($note), 'resolved_at' => now()]);

            $this->notify($order->buyer_id, 'dispute_resolved', 'Spor', $order,
                $refundBuyer ? 'Spor rozhodnutý: dostaneš peniaze späť' : 'Spor rozhodnutý v prospech predajcu',
                "{$order->product_name}: {$order->resolution_note}");

            if ($refundBuyer) {
                $this->notify($order->seller_id, 'dispute_resolved', 'Spor', $order,
                    'Spor rozhodnutý v prospech kupujúceho',
                    "{$order->product_name}: {$order->resolution_note}");

                return $this->refundBuyer($order, OrderStatus::Refunded, 'resolved_at', $order->resolution_note);
            }

            return $this->release($order, $order->resolution_note);
        });
    }

    /**
     * @return array{price: int, fee: int, total: int, seller_amount: int}
     */
    public function pricingFor(int $priceCents): array
    {
        $fee = config('marketplace.fee_fixed_cents') + (int) round($priceCents * config('marketplace.fee_percent') / 100);

        return ['price' => $priceCents, 'fee' => $fee, 'total' => $priceCents + $fee, 'seller_amount' => $priceCents];
    }

    private function markPaid(Order $order, CheckoutState $state): Order
    {
        return $this->locked($order, function (Order $order) use ($state): Order {
            if ($order->status !== OrderStatus::Pending) {
                return $order;
            }

            $order->update([
                'status' => OrderStatus::Paid,
                'stripe_payment_intent_id' => $state->paymentIntentId,
                'stripe_charge_id' => $state->chargeId,
                'checkout_url' => null,
                'paid_at' => now(),
            ]);

            Product::query()->whereKey($order->product_id)->update(['sold_at' => now()]);

            $this->notify($order->seller_id, 'sale_paid', 'Predaj', $order,
                'Niekto kúpil tvoj inzerát',
                $order->seller->hasActiveBalance()
                    ? "{$order->product_name} za {$this->money($order->price_cents)}. Odošli tovar do {$order->shipDeadline()->format('j. n. Y')}."
                    : "{$order->product_name} za {$this->money($order->price_cents)}. Aktivuj si peňaženku a odošli tovar do {$order->shipDeadline()->format('j. n. Y')}, inak sa objednávka zruší.");
            $this->notify($order->buyer_id, 'purchase_paid', 'Nákup', $order,
                'Platba prijatá',
                "{$order->product_name}: predajca dostane peniaze až keď potvrdíš doručenie.");

            return $order;
        });
    }

    private function markExpired(Order $order): Order
    {
        return $this->locked($order, function (Order $order): Order {
            if ($order->status === OrderStatus::Pending) {
                $order->update(['status' => OrderStatus::Expired, 'checkout_url' => null, 'expired_at' => now()]);
            }

            return $order;
        });
    }

    private function freeze(Order $order, string $reason): Order
    {
        $order->update([
            'status' => OrderStatus::Disputed,
            'dispute_reason' => $reason,
            'disputed_at' => now(),
            'auto_release_at' => null,
        ]);

        $this->notify($order->seller_id, 'sale_disputed', 'Spor', $order,
            'Kupujúci nahlásil problém',
            "{$order->product_name}: platba je pozastavená, kým to neposúdi admin.");
        $this->notifyAdmins('dispute_opened', $order, 'Nový spor čaká na rozhodnutie', "{$order->number} · {$order->product_name}");

        return $order;
    }

    private function release(Order $order, string $reason): Order
    {
        $order->forceFill([
            'status' => OrderStatus::Releasing,
            'resolution_note' => $order->resolution_note ?? $reason,
            'auto_release_at' => null,
        ])->save();

        return $this->attemptPayout($order);
    }

    private function attemptPayout(Order $order): Order
    {
        $seller = User::query()->findOrFail($order->seller_id);

        try {
            if (blank($seller->stripe_account_id)) {
                throw new PaymentGatewayException('Seller has no Stripe account.');
            }

            $transferId = $this->gateway->transfer($order, $seller->stripe_account_id);
        } catch (PaymentGatewayException $e) {
            report($e);

            if ($order->payout_error === null) {
                $this->notifyAdmins('payout_failed', $order, 'Výplata predajcovi zlyhala',
                    "{$order->number} · {$order->product_name}: {$e->getMessage()}");
            }

            $order->forceFill(['payout_error' => $e->getMessage()])->save();

            return $order;
        }

        $order->forceFill([
            'status' => OrderStatus::Completed,
            'stripe_transfer_id' => $transferId,
            'payout_error' => null,
            'completed_at' => now(),
        ])->save();

        $this->notify($order->seller_id, 'sale_completed', 'Predaj', $order,
            'Peniaze máš v peňaženke',
            "{$order->product_name}: {$this->money($order->seller_amount_cents)} je v tvojej peňaženke. Kedy sa dajú vybrať na účet, uvidíš v peňaženke.");

        return $order;
    }

    private function refundBuyer(Order $order, OrderStatus $status, string $stampColumn, string $reason): Order
    {
        try {
            $refundId = $this->gateway->refund($order);
        } catch (PaymentGatewayException $e) {
            report($e);

            throw new EscrowException('Vrátenie peňazí sa nepodarilo. Skús to o chvíľu znova alebo kontaktuj podporu.');
        }

        $order->forceFill([
            'status' => $status,
            'stripe_refund_id' => $refundId,
            $stampColumn => now(),
            'auto_release_at' => null,
            'resolution_note' => $order->resolution_note ?? $reason,
        ])->save();

        Product::query()->whereKey($order->product_id)->update(['sold_at' => null]);

        return $order;
    }

    private function notifyAdmins(string $kind, Order $order, string $title, string $body): void
    {
        $this->notify(User::query()->where('role', 'admin')->pluck('id')->all(), $kind, 'Spor', $order, $title, $body);
    }

    /**
     * @param  int|list<int>  $userIds
     */
    private function notify(int|array $userIds, string $kind, string $type, Order $order, string $title, string $body): void
    {
        DB::afterCommit(function () use ($userIds, $kind, $type, $order, $title, $body): void {
            try {
                User::query()
                    ->whereIn('id', (array) $userIds)
                    ->get()
                    ->each(fn (User $user) => $user->notify(new OrderNotification($kind, $type, $order->id, $title, $body)));
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' €';
    }

    /**
     * @param  callable(Order): Order  $callback
     */
    private function locked(Order $order, callable $callback): Order
    {
        return DB::transaction(function () use ($order, $callback): Order {
            return $callback(Order::query()->lockForUpdate()->findOrFail($order->getKey()));
        });
    }

    private function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            throw new EscrowException($message);
        }
    }
}
