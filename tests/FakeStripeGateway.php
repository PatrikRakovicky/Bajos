<?php

namespace Tests;

use App\Enums\SellerAccountState;
use App\Models\Order;
use App\Models\User;
use App\Services\Payments\CheckoutSession;
use App\Services\Payments\CheckoutState;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PendingFunds;
use App\Services\Payments\SellerAccountStatus;
use App\Services\Payments\SellerBalance;
use App\Services\Payments\SellerIdentity;
use App\Services\Payments\SellerPayout;
use App\Services\Payments\StripeGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class FakeStripeGateway extends StripeGateway
{
    /** @var 'open'|'complete'|'expired' */
    public string $checkoutStatus = 'complete';

    public bool $failTransfers = false;

    public bool $failRefunds = false;

    public SellerAccountState $sellerState = SellerAccountState::Active;

    public ?bool $transfersEnabled = null;

    /** @var array<string, SellerIdentity> */
    public array $identities = [];

    /** @var array<string, string> */
    public array $bankAccounts = [];

    /** @var array<string, string> */
    public array $bankHolders = [];

    /** @var list<string> */
    public array $verificationLinks = [];

    /** @var list<string> */
    public array $expiredSessions = [];

    /** @var list<int> */
    public array $refunds = [];

    /** @var list<int> */
    public array $transfers = [];

    public array $balances = [];

    /** @var list<PendingFunds> */
    public array $pendingFunds = [];

    /** @var list<SellerPayout> */
    public array $payouts = [];

    public function __construct() {}

    public function createCheckout(Order $order, User $buyer, string $successUrl, string $cancelUrl): CheckoutSession
    {
        $id = 'cs_fake_'.Str::random(24);

        return new CheckoutSession(
            $id,
            str_replace('{CHECKOUT_SESSION_ID}', $id, $successUrl),
            CarbonImmutable::now()->addMinutes((int) config('marketplace.checkout_minutes')),
        );
    }

    public function retrieveCheckout(string $sessionId): CheckoutState
    {
        return new CheckoutState(
            status: $this->checkoutStatus,
            paid: $this->checkoutStatus === 'complete',
            paymentIntentId: $this->checkoutStatus === 'complete' ? 'pi_fake_'.substr($sessionId, -12) : null,
            chargeId: $this->checkoutStatus === 'complete' ? 'ch_fake_'.substr($sessionId, -12) : null,
        );
    }

    public function expireCheckout(string $sessionId): void
    {
        $this->expiredSessions[] = $sessionId;
    }

    public function refund(Order $order): string
    {
        if ($this->failRefunds) {
            throw new PaymentGatewayException('Fake refund failure');
        }

        $this->refunds[] = $order->id;

        return 're_fake_'.$order->id;
    }

    public function transfer(Order $order, string $destinationAccountId): string
    {
        if ($this->failTransfers) {
            throw new PaymentGatewayException('Fake transfer failure');
        }

        $this->transfers[] = $order->id;
        $this->balances[$destinationAccountId] = ($this->balances[$destinationAccountId] ?? 0) + $order->seller_amount_cents;

        return 'tr_fake_'.$order->id;
    }

    public function createSellerAccount(User $seller, SellerIdentity $identity, string $ip): string
    {
        $this->identities['acct_fake_'.$seller->id] = $identity;

        return 'acct_fake_'.$seller->id;
    }

    public function updateSellerIdentity(string $accountId, SellerIdentity $identity): void
    {
        $this->identities[$accountId] = $identity;
    }

    public function addBankAccount(string $accountId, string $iban, string $holderName): string
    {
        $this->bankAccounts[$accountId] = $iban;
        $this->bankHolders[$accountId] = $holderName;

        return substr($iban, -4);
    }

    public function verificationUrl(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        $this->verificationLinks[] = $accountId;

        return 'https://connect.stripe.test/setup/'.$accountId.'?return='.urlencode($returnUrl);
    }

    public function sellerAccountStatus(string $accountId): SellerAccountStatus
    {
        $transfers = $this->transfersEnabled ?? $this->sellerState === SellerAccountState::Active;

        $iban = $this->bankAccounts[$accountId] ?? null;

        return new SellerAccountStatus($this->sellerState, $transfers, $transfers && $iban !== null, $iban ? substr($iban, -4) : null);
    }

    public function sellerBalance(string $accountId, string $currency): SellerBalance
    {
        return new SellerBalance($this->balances[$accountId] ?? 0, array_sum(array_column($this->pendingFunds, 'amountCents')), $currency);
    }

    public function pendingFunds(string $accountId, string $currency): array
    {
        return $this->pendingFunds;
    }

    public function withdraw(string $accountId, int $amountCents, string $currency): SellerPayout
    {
        if ($amountCents > ($this->balances[$accountId] ?? 0)) {
            throw new PaymentGatewayException('Fake: insufficient balance');
        }

        $this->balances[$accountId] -= $amountCents;

        return $this->payouts[] = new SellerPayout(
            'po_fake_'.Str::random(10), $amountCents, $currency, 'pending', CarbonImmutable::now(), CarbonImmutable::now()->addDays(2),
        );
    }

    public function sellerPayouts(string $accountId, int $limit = 10): array
    {
        return array_reverse($this->payouts);
    }
}
