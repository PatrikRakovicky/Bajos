<?php

namespace Tests\Feature;

use App\Enums\SellerAccountState;
use App\Services\Payments\StripeGateway;
use Stripe\Account;
use Stripe\AccountLink;
use Stripe\StripeClient;
use Tests\TestCase;

class StripeGatewayTest extends TestCase
{
    public function test_verification_page_asks_for_a_document_stripe_only_needs_eventually(): void
    {
        $stripe = new class('sk_test_fake') extends StripeClient
        {
            /** @var array<string, mixed> */
            public array $linkParams = [];

            public function request($method, $path, $params, $opts)
            {
                if ($path === '/v1/account_links') {
                    $this->linkParams = $params;

                    return AccountLink::constructFrom(['object' => 'account_link', 'url' => 'https://connect.stripe.test/setup']);
                }

                return Account::constructFrom([
                    'id' => 'acct_1',
                    'object' => 'account',
                    'capabilities' => ['transfers' => 'active'],
                    'payouts_enabled' => true,
                    'requirements' => [
                        'currently_due' => [],
                        'past_due' => [],
                        'eventually_due' => ['individual.verification.document'],
                        'pending_verification' => [],
                        'disabled_reason' => null,
                        'errors' => [['requirement' => 'individual.verification.document', 'code' => 'verification_failed_keyed_identity', 'reason' => 'Not verified.']],
                    ],
                ]);
            }
        };
        $gateway = new StripeGateway($stripe);

        $this->assertSame(SellerAccountState::DocumentRequired, $gateway->sellerAccountStatus('acct_1')->state);

        $gateway->verificationUrl('acct_1', 'https://bajos.test/penazenka', 'https://bajos.test/penazenka?overenie=znova');

        $this->assertSame('eventually_due', $stripe->linkParams['collection_options']['fields']);
    }
}
