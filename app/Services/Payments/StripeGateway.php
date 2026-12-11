<?php

namespace App\Services\Payments;

use App\Enums\SellerAccountState;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Stripe\Exception\ApiErrorException;
use Stripe\Payout;
use Stripe\StripeClient;

class StripeGateway
{
    public function __construct(private readonly StripeClient $stripe) {}

    public function createCheckout(Order $order, User $buyer, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $session = $this->call(fn () => $this->stripe->checkout->sessions->create([
            'mode' => 'payment',
            'client_reference_id' => (string) $order->id,
            'customer_email' => $buyer->email,
            'locale' => 'sk',
            'line_items' => $this->lineItems($order),
            'payment_intent_data' => [
                'transfer_group' => $order->transferGroup(),
                'description' => $order->number.' · '.$order->product_name,
                'metadata' => ['order_id' => $order->id],
            ],
            'metadata' => ['order_id' => $order->id],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'expires_at' => now()->addMinutes((int) config('marketplace.checkout_minutes'))->getTimestamp(),
        ], ['idempotency_key' => $this->idempotencyKey($order, 'checkout')]));

        return new CheckoutSession($session->id, $session->url, CarbonImmutable::createFromTimestamp($session->expires_at));
    }

    public function retrieveCheckout(string $sessionId): CheckoutState
    {
        $session = $this->call(fn () => $this->stripe->checkout->sessions->retrieve($sessionId, [
            'expand' => ['payment_intent'],
        ]));

        $paymentIntent = $session->payment_intent;

        return new CheckoutState(
            status: $session->status,
            paid: $session->payment_status === 'paid',
            paymentIntentId: is_string($paymentIntent) ? $paymentIntent : $paymentIntent?->id,
            chargeId: is_string($paymentIntent) ? null : $this->idOf($paymentIntent?->latest_charge),
        );
    }

    public function expireCheckout(string $sessionId): void
    {
        $this->call(fn () => $this->stripe->checkout->sessions->expire($sessionId));
    }

    public function refund(Order $order): string
    {
        $refund = $this->call(fn () => $this->stripe->refunds->create([
            'payment_intent' => $order->stripe_payment_intent_id,
            'metadata' => ['order_id' => $order->id],
        ], ['idempotency_key' => $this->idempotencyKey($order, 'refund')]));

        return $refund->id;
    }

    public function transfer(Order $order, string $destinationAccountId): string
    {
        $transfer = $this->call(fn () => $this->stripe->transfers->create([
            'amount' => $order->seller_amount_cents,
            'currency' => strtolower($order->currency),
            'destination' => $destinationAccountId,
            'transfer_group' => $order->transferGroup(),
            'source_transaction' => $order->stripe_charge_id,
            'description' => $order->number.' · '.$order->product_name,
            'metadata' => ['order_id' => $order->id],
        ], ['idempotency_key' => $this->idempotencyKey($order, 'transfer')]));

        return $transfer->id;
    }

    public function createSellerAccount(User $seller, SellerIdentity $identity, string $ip): string
    {
        $account = $this->call(fn () => $this->stripe->accounts->create([
            'country' => $identity->country,
            'email' => $seller->email,
            'business_type' => 'individual',
            'controller' => [
                'stripe_dashboard' => ['type' => 'none'],
                'requirement_collection' => 'application',
                'fees' => ['payer' => 'application'],
                'losses' => ['payments' => 'application'],
            ],
            'capabilities' => ['transfers' => ['requested' => true]],
            'business_profile' => [
                'mcc' => '5931',
                'product_description' => 'Predaj vlastných použitých vecí na bazári '.config('app.name'),
            ],
            'individual' => $this->individual($identity) + ['email' => $seller->email],
            'tos_acceptance' => ['date' => now()->getTimestamp(), 'ip' => $ip],
            'settings' => ['payouts' => ['schedule' => ['interval' => 'manual']]],
            'metadata' => ['user_id' => $seller->id],
        ], ['idempotency_key' => $this->idempotencyKey($seller, 'balance-'.md5(serialize([$identity, $ip])))]));

        return $account->id;
    }

    public function updateSellerIdentity(string $accountId, SellerIdentity $identity): void
    {
        $this->call(fn () => $this->stripe->accounts->update($accountId, ['individual' => $this->individual($identity)]));
    }

    public function addBankAccount(string $accountId, string $iban, string $holderName): string
    {
        $bank = $this->call(fn () => $this->stripe->accounts->createExternalAccount($accountId, [
            'external_account' => [
                'object' => 'bank_account',
                'country' => strtoupper(substr($iban, 0, 2)),
                'currency' => strtolower(config('marketplace.currency')),
                'account_number' => $iban,
                'account_holder_name' => $holderName,
            ],
            'default_for_currency' => true,
        ]));

        return (string) $bank->last4;
    }

    public function verificationUrl(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        return $this->call(fn () => $this->stripe->accountLinks->create([
            'account' => $accountId,
            'type' => 'account_onboarding',
            'collection_options' => ['fields' => 'eventually_due'],
            'return_url' => $returnUrl,
            'refresh_url' => $refreshUrl,
        ]))->url;
    }

    public function sellerAccountStatus(string $accountId): SellerAccountStatus
    {
        $account = $this->call(fn () => $this->stripe->accounts->retrieve($accountId));
        $requirements = $account->requirements;

        $due = array_values(array_diff([...($requirements['currently_due'] ?? []), ...($requirements['past_due'] ?? [])], ['external_account']));
        $errors = $requirements['errors'] ?? [];
        $wantsDocument = collect([...$due, ...array_map(fn ($error) => $error['requirement'], $errors)])
            ->contains(fn (string $field) => str_contains($field, 'verification.document') || str_contains($field, 'verification.additional_document'));
        $transfersEnabled = ($account->capabilities['transfers'] ?? null) === 'active';

        $state = match (true) {
            str_starts_with((string) ($requirements['disabled_reason'] ?? ''), 'rejected') => SellerAccountState::Rejected,
            $wantsDocument => SellerAccountState::DocumentRequired,
            $errors !== [] => SellerAccountState::Failed,
            $due !== [] => SellerAccountState::Incomplete,
            ! empty($requirements['pending_verification']) || ! $transfersEnabled => SellerAccountState::Verifying,
            default => SellerAccountState::Active,
        };

        return new SellerAccountStatus(
            state: $state,
            transfersEnabled: $transfersEnabled,
            payoutsEnabled: $transfersEnabled && (bool) $account->payouts_enabled,
            bankLast4: $account['external_accounts']['data'][0]['last4'] ?? null,
        );
    }

    /** @return array<string, mixed> */
    private function individual(SellerIdentity $identity): array
    {
        return [
            'first_name' => $identity->firstName,
            'last_name' => $identity->lastName,
            'dob' => ['day' => $identity->birthDate->day, 'month' => $identity->birthDate->month, 'year' => $identity->birthDate->year],
            'address' => [
                'line1' => $identity->addressLine1,
                'city' => $identity->city,
                'postal_code' => $identity->postalCode,
                'country' => $identity->country,
            ],
        ];
    }

    public function sellerBalance(string $accountId, string $currency): SellerBalance
    {
        $balance = $this->call(fn () => $this->stripe->balance->retrieve(null, ['stripe_account' => $accountId]));
        $sum = fn ($entries): int => (int) collect($entries)->where('currency', strtolower($currency))->sum('amount');

        return new SellerBalance($sum($balance->available), $sum($balance->pending), $currency);
    }

    /** @return list<PendingFunds> */
    public function pendingFunds(string $accountId, string $currency): array
    {
        $transactions = $this->call(fn () => $this->stripe->balanceTransactions->all(['limit' => 100], ['stripe_account' => $accountId]));

        return collect($transactions->data)
            ->filter(fn ($transaction): bool => $transaction->status === 'pending' && $transaction->currency === strtolower($currency) && $transaction->net > 0)
            ->groupBy(fn ($transaction): string => CarbonImmutable::createFromTimestamp($transaction->available_on, config('app.timezone'))->toDateString())
            ->sortKeys()
            ->map(fn ($group, string $date): PendingFunds => new PendingFunds((int) $group->sum('net'), CarbonImmutable::parse($date)))
            ->values()
            ->all();
    }

    public function withdraw(string $accountId, int $amountCents, string $currency): SellerPayout
    {
        $payout = $this->call(fn () => $this->stripe->payouts->create([
            'amount' => $amountCents,
            'currency' => strtolower($currency),
            'statement_descriptor' => config('app.name'),
        ], ['stripe_account' => $accountId]));

        return $this->toPayout($payout);
    }

    /** @return list<SellerPayout> */
    public function sellerPayouts(string $accountId, int $limit = 10): array
    {
        $payouts = $this->call(fn () => $this->stripe->payouts->all(['limit' => $limit], ['stripe_account' => $accountId]));

        return array_map($this->toPayout(...), $payouts->data);
    }

    private function toPayout(Payout $payout): SellerPayout
    {
        return new SellerPayout(
            $payout->id,
            $payout->amount,
            strtoupper($payout->currency),
            $payout->status,
            CarbonImmutable::createFromTimestamp($payout->created),
            CarbonImmutable::createFromTimestamp($payout->arrival_date),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lineItems(Order $order): array
    {
        $line = fn (string $name, int $cents): array => [
            'quantity' => 1,
            'price_data' => [
                'currency' => strtolower($order->currency),
                'unit_amount' => $cents,
                'product_data' => ['name' => $name],
            ],
        ];

        $items = [$line($order->product_name, $order->price_cents)];

        if ($order->total_cents > $order->price_cents) {
            $items[] = $line('Ochrana kupujúceho', $order->total_cents - $order->price_cents);
        }

        return $items;
    }

    private function idempotencyKey(Order|User $model, string $action): string
    {
        return sprintf('%s-%d-%d-%s', $model instanceof Order ? 'order' : 'user', $model->getKey(), $model->created_at?->getTimestamp() ?? 0, $action);
    }

    private function idOf(mixed $value): ?string
    {
        return is_string($value) ? $value : $value?->id;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $request
     * @return T
     */
    private function call(callable $request): mixed
    {
        try {
            return $this->ignoringNotices($request);
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException('Stripe: '.$e->getMessage(), previous: $e);
        }
    }

    private function ignoringNotices(callable $request): mixed
    {
        $previous = set_error_handler(static function (int $level, string $message, string $file = '', int $line = 0) use (&$previous): bool {
            if ($level === E_USER_WARNING && str_contains(str_replace('\\', '/', $file), 'stripe/stripe-php/')) {
                return true;
            }

            return $previous !== null && $previous($level, $message, $file, $line) !== false;
        });

        try {
            return $request();
        } finally {
            restore_error_handler();
        }
    }
}
