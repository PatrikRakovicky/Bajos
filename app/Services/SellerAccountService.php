<?php

namespace App\Services;

use App\Enums\SellerAccountState;
use App\Exceptions\EscrowException;
use App\Models\User;
use App\Notifications\AccountNotification;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PendingFunds;
use App\Services\Payments\SellerBalance;
use App\Services\Payments\SellerIdentity;
use App\Services\Payments\SellerPayout;
use App\Services\Payments\StripeGateway;
use Throwable;

class SellerAccountService
{
    public function __construct(private readonly StripeGateway $gateway) {}

    public function activate(User $seller, SellerIdentity $identity, string $ip): User
    {
        try {
            if (blank($seller->stripe_account_id)) {
                $seller->forceFill(['stripe_account_id' => $this->gateway->createSellerAccount($seller, $identity, $ip)])->save();
            } else {
                $this->gateway->updateSellerIdentity($seller->stripe_account_id, $identity);
            }
        } catch (PaymentGatewayException $e) {
            report($e);

            throw new EscrowException('Údaje sa nepodarilo odoslať na overenie. Skontroluj ich a skús to znova.');
        }

        $this->rememberIdentity($seller, $identity);

        return $this->refresh($seller, notify: false);
    }

    public function addBankAccount(User $seller, string $iban, string $holderName): User
    {
        $this->ensureStarted($seller);
        $iban = strtoupper((string) preg_replace('/\s+/', '', $iban));

        try {
            $last4 = $this->gateway->addBankAccount($seller->stripe_account_id, $iban, $holderName);
        } catch (PaymentGatewayException $e) {
            report($e);

            throw new EscrowException('Tento bankový účet sa nepodarilo pridať. Skontroluj IBAN.');
        }

        $seller->forceFill(['bank_last4' => $last4])->save();

        return $this->refresh($seller, notify: false);
    }

    public function verificationUrl(User $seller): string
    {
        $this->ensureStarted($seller);

        try {
            return $this->gateway->verificationUrl(
                $seller->stripe_account_id,
                returnUrl: route('wallet', ['overenie' => 'hotovo']),
                refreshUrl: route('wallet', ['overenie' => 'znova']),
            );
        } catch (PaymentGatewayException $e) {
            report($e);

            throw new EscrowException('Overenie sa teraz nedá otvoriť. Skús to o chvíľu znova.');
        }
    }

    public function refresh(User $seller, bool $notify = true): User
    {
        if (blank($seller->stripe_account_id)) {
            return $seller;
        }

        $status = $this->gateway->sellerAccountStatus($seller->stripe_account_id);
        $previous = $seller->stripe_account_state;

        $seller->forceFill([
            'stripe_account_state' => $status->state,
            'stripe_transfers_enabled' => $status->transfersEnabled,
            'stripe_payouts_enabled' => $status->payoutsEnabled,
            'bank_last4' => $status->bankLast4 ?? $seller->bank_last4,
        ])->save();

        if ($notify && $previous !== $status->state) {
            $this->notifyStateChange($seller, $status->state);
        }

        return $seller;
    }

    public function balance(User $seller): ?SellerBalance
    {
        if (! $seller->hasActiveBalance()) {
            return null;
        }

        return $this->gateway->sellerBalance($seller->stripe_account_id, config('marketplace.currency'));
    }

    public function withdrawAll(User $seller): SellerPayout
    {
        if (! $seller->hasActiveBalance()) {
            throw new EscrowException('Najprv si aktivuj peňaženku.');
        }

        if (! $seller->canWithdraw()) {
            throw new EscrowException(blank($seller->bank_last4)
                ? 'Najprv pridaj bankový účet, kam ti máme peniaze poslať.'
                : 'Bankový účet sa ešte overuje. Skús to o chvíľu.');
        }

        try {
            $balance = $this->gateway->sellerBalance($seller->stripe_account_id, config('marketplace.currency'));

            if ($balance->availableCents < 1) {
                throw new EscrowException($balance->pendingCents > 0
                    ? 'Peniaze ešte nie sú dostupné na výber. Uvoľnia sa o pár dní.'
                    : 'V peňaženke nemáš nič na výber.');
            }

            return $this->gateway->withdraw($seller->stripe_account_id, $balance->availableCents, $balance->currency);
        } catch (PaymentGatewayException $e) {
            report($e);

            throw new EscrowException('Výber sa nepodaril. Skús to o chvíľu znova.');
        }
    }

    /** @return list<PendingFunds> */
    public function pendingFunds(User $seller): array
    {
        return $seller->hasActiveBalance() ? $this->gateway->pendingFunds($seller->stripe_account_id, config('marketplace.currency')) : [];
    }

    /** @return list<SellerPayout> */
    public function payouts(User $seller): array
    {
        return $seller->hasActiveBalance() ? $this->gateway->sellerPayouts($seller->stripe_account_id) : [];
    }

    private function rememberIdentity(User $seller, SellerIdentity $identity): void
    {
        $seller->forceFill([
            'legal_first_name' => $identity->firstName,
            'legal_last_name' => $identity->lastName,
            'birth_date' => $identity->birthDate->toDateString(),
            'address_line1' => $identity->addressLine1,
            'address_city' => $identity->city,
            'address_postal_code' => $identity->postalCode,
        ])->save();
    }

    private function notifyStateChange(User $seller, SellerAccountState $state): void
    {
        [$title, $body] = match ($state) {
            SellerAccountState::Active => ['Peňaženka je aktívna', 'Tvoje údaje sú overené. Peniaze z predajov ti prídu do peňaženky.'],
            SellerAccountState::Failed => ['Skontroluj svoje údaje', 'Nepodarilo sa overiť tvoje meno, dátum narodenia alebo adresu. Oprav ich v peňaženke.'],
            SellerAccountState::DocumentRequired => ['Potrebujeme overiť tvoju totožnosť', 'Over svoju totožnosť v peňaženke, aby ti mohli prísť peniaze. Zaberie to minútu.'],
            SellerAccountState::Rejected => ['Peňaženka sa nedá používať', 'Overenie bolo zamietnuté. Ak ide o omyl, napíš nám.'],
            default => [null, null],
        };

        if ($title === null) {
            return;
        }

        try {
            $seller->notify(new AccountNotification('balance_'.$state->value, $title, $body, route('wallet')));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function ensureStarted(User $seller): void
    {
        if (blank($seller->stripe_account_id)) {
            throw new EscrowException('Najprv si aktivuj peňaženku.');
        }
    }
}
