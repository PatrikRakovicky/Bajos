<?php

namespace Tests\Feature;

use App\Enums\SellerAccountState;
use App\Models\User;
use App\Rules\ValidIban;
use App\Services\Payments\PendingFunds;
use App\Services\SellerAccountService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SellerBalanceTest extends TestCase
{
    use InteractsWithMarketplace, RefreshDatabase;

    private const IBAN = 'SK31 1200 0000 1987 4263 7541';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_seller_activates_their_balance_with_name_birth_date_and_address(): void
    {
        $seller = User::factory()->create();

        $this->fillActivation(Livewire::actingAs($seller)->test('pages::wallet'))
            ->call('activate')
            ->assertHasNoErrors();

        $seller->refresh();
        $this->assertSame('acct_fake_'.$seller->id, $seller->stripe_account_id);
        $this->assertTrue($seller->hasActiveBalance());
        $this->assertFalse($seller->canWithdraw());
        $this->assertSame('Ján Novák', $seller->legal_name);
        $this->assertSame('1990-05-17', $seller->birth_date);
        $this->assertSame('92901', $seller->address_postal_code);
        $this->assertSame('Hlavná 12', $this->gateway()->identities[$seller->stripe_account_id]->addressLine1);
        $this->assertArrayNotHasKey($seller->stripe_account_id, $this->gateway()->bankAccounts);
    }

    public function test_activation_button_is_busy_only_while_activating(): void
    {
        Livewire::actingAs(User::factory()->create())->test('pages::wallet')
            ->assertSeeHtml('wire:target="activate"');
    }

    public function test_activation_form_is_prefilled_from_registration(): void
    {
        $seller = User::factory()->create(['username' => 'Ján Novák', 'location' => 'Nitra']);

        Livewire::actingAs($seller)->test('pages::wallet')
            ->assertSet('firstName', 'Ján')
            ->assertSet('lastName', 'Novák')
            ->assertSet('city', 'Nitra');
    }

    public function test_activation_needs_an_adult(): void
    {
        $this->fillActivation(Livewire::actingAs(User::factory()->create())->test('pages::wallet'))
            ->set('birthDate', now()->subYears(17)->toDateString())
            ->call('activate')
            ->assertHasErrors('birthDate');

        $this->assertSame([], $this->gateway()->identities);
    }

    public function test_seller_corrects_details_that_failed_verification(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::Failed, 'legal_first_name' => 'Jan']);
        $this->gateway()->sellerState = SellerAccountState::Failed;

        $page = Livewire::actingAs($seller)->test('pages::wallet')->assertSet('firstName', 'Jan')->assertSee('Údaje sa nepodarilo overiť');
        $this->gateway()->sellerState = SellerAccountState::Active;
        $this->fillActivation($page)->call('activate');

        $this->assertSame('Ján', $this->gateway()->identities['acct_1']->firstName);
        $this->assertSame(SellerAccountState::Active, $seller->fresh()->stripe_account_state);
    }

    public function test_first_withdrawal_asks_for_the_bank_account_and_then_withdraws(): void
    {
        $order = $this->shippedOrder();
        $seller = $order->seller;
        $seller->forceFill(['stripe_account_id' => 'acct_fake_'.$seller->id, 'stripe_payouts_enabled' => false, 'bank_last4' => null])->save();
        $this->escrow()->confirm($order, $order->buyer);

        Livewire::actingAs($seller)->test('pages::wallet')
            ->call('withdraw')
            ->assertSet('showBankForm', true)
            ->assertSet('withdrawAfterBank', true)
            ->set('iban', self::IBAN)
            ->call('saveBankAccount')
            ->assertHasNoErrors()
            ->assertSet('showBankForm', false);

        $this->assertSame('SK3112000000198742637541', $this->gateway()->bankAccounts[$seller->stripe_account_id]);
        $this->assertSame('7541', $seller->fresh()->bank_last4);
        $this->assertSame($seller->username, $this->gateway()->bankHolders[$seller->stripe_account_id]);
        $this->assertSame($order->seller_amount_cents, $this->gateway()->payouts[0]->amountCents);
    }

    public function test_invalid_iban_is_refused(): void
    {
        Livewire::actingAs($this->seller())->test('pages::wallet')
            ->call('openBankForm')
            ->set('iban', 'SK31 1200 0000 1987 4263 7542')
            ->call('saveBankAccount')
            ->assertHasErrors('iban');

        $this->assertSame([], $this->gateway()->bankAccounts);
    }

    public function test_iban_rule_accepts_valid_numbers_with_spaces(): void
    {
        $this->assertTrue(Validator::make(['iban' => self::IBAN], ['iban' => new ValidIban])->passes());
        $this->assertTrue(Validator::make(['iban' => 'DE89370400440532013000'], ['iban' => new ValidIban])->passes());
        $this->assertFalse(Validator::make(['iban' => 'SK00'], ['iban' => new ValidIban])->passes());
    }

    public function test_opening_the_wallet_picks_up_the_result_of_stripes_check(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::Verifying]);
        $this->gateway()->sellerState = SellerAccountState::DocumentRequired;

        Livewire::actingAs($seller)->test('pages::wallet')->assertSee('Over svoju totožnosť');

        $this->assertSame(SellerAccountState::DocumentRequired, $seller->fresh()->stripe_account_state);
        $this->assertSame('balance_document_required', $seller->notifications()->sole()->data['kind']);
    }

    public function test_identity_check_happens_on_stripes_page(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::DocumentRequired]);
        $this->gateway()->sellerState = SellerAccountState::DocumentRequired;

        Livewire::actingAs($seller)->test('pages::wallet')
            ->assertSee('Over svoju totožnosť')
            ->call('verify')
            ->assertRedirect('https://connect.stripe.test/setup/acct_1?return='.urlencode(route('wallet', ['overenie' => 'hotovo'])));

        $this->assertSame(['acct_1'], $this->gateway()->verificationLinks);
    }

    #[DataProvider('setupSteps')]
    public function test_stepper_shows_where_the_seller_is(?SellerAccountState $state, ?string $bankLast4, ?int $step): void
    {
        $seller = User::factory()->create([
            'stripe_account_id' => $state ? 'acct_1' : null,
            'stripe_account_state' => $state,
            'stripe_transfers_enabled' => $state === SellerAccountState::Active,
            'bank_last4' => $bankLast4,
        ]);
        $this->gateway()->sellerState = $state ?? SellerAccountState::Active;

        $page = Livewire::actingAs($seller)->test('pages::wallet');

        $this->assertSame($step, $page->instance()->setupStep);
        $step ? $page->assertSee('Nastavenie peňaženky') : $page->assertDontSee('Nastavenie peňaženky');
    }

    /** @return array<string, array{?SellerAccountState, ?string, ?int}> */
    public static function setupSteps(): array
    {
        return [
            'not started' => [null, null, 1],
            'incomplete' => [SellerAccountState::Incomplete, null, 1],
            'failed' => [SellerAccountState::Failed, null, 1],
            'verifying' => [SellerAccountState::Verifying, null, 2],
            'document required' => [SellerAccountState::DocumentRequired, null, 2],
            'active without bank' => [SellerAccountState::Active, null, 3],
            'all done' => [SellerAccountState::Active, '7541', null],
            'rejected' => [SellerAccountState::Rejected, null, null],
        ];
    }

    public function test_seller_returning_from_stripe_is_told_the_result(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::DocumentRequired]);
        $this->gateway()->sellerState = SellerAccountState::DocumentRequired;

        $page = Livewire::withQueryParams(['overenie' => 'hotovo'])->actingAs($seller)->test('pages::wallet')
            ->assertSee('Overenie ešte nie je dokončené');

        $this->gateway()->sellerState = SellerAccountState::Active;

        $page->call('refreshStatus')
            ->assertDispatched('wirekit-toast', variant: 'success')
            ->assertSee('Overenie je hotové')
            ->assertDontSee('Overenie ešte nie je dokončené');
    }

    public function test_status_stays_visible_while_stripe_rechecks_an_active_wallet(): void
    {
        $seller = $this->seller();
        $seller->forceFill(['stripe_account_state' => SellerAccountState::Verifying])->save();
        $this->gateway()->sellerState = SellerAccountState::Verifying;
        $this->gateway()->transfersEnabled = true;

        Livewire::actingAs($seller)->test('pages::wallet')
            ->assertSee('Dostupné na výber')
            ->assertSee('Overujeme tvoje údaje');
    }

    public function test_wallet_says_when_pending_money_can_be_withdrawn(): void
    {
        $this->gateway()->pendingFunds = [new PendingFunds(200, CarbonImmutable::parse('2026-12-18'))];

        Livewire::actingAs($this->seller())->test('pages::wallet')
            ->assertSee('Vybrať sa dá od 18. 12. 2026.')
            ->assertSee('od 18. 12. 2026');
    }

    public function test_sale_says_what_happens_next(): void
    {
        $order = $this->shippedOrder();

        Livewire::actingAs($order->seller)->test('pages::wallet')
            ->assertSee('Čaká na potvrdenie kupujúcim')
            ->assertSee('Čakáme, kým kupujúci potvrdí doručenie.');
    }

    public function test_expired_verification_link_is_replaced(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::DocumentRequired]);
        $this->gateway()->sellerState = SellerAccountState::DocumentRequired;

        $this->actingAs($seller)->get(route('wallet', ['overenie' => 'znova']))->assertRedirect();

        $this->assertSame(['acct_1'], $this->gateway()->verificationLinks);
    }

    public function test_bank_account_given_on_stripes_page_is_remembered(): void
    {
        $seller = User::factory()->create(['stripe_account_id' => 'acct_1', 'stripe_account_state' => SellerAccountState::Verifying]);
        $this->gateway()->bankAccounts['acct_1'] = 'SK3112000000198742637541';

        app(SellerAccountService::class)->refresh($seller);

        $this->assertSame('7541', $seller->fresh()->bank_last4);
        $this->assertTrue($seller->fresh()->canWithdraw());
    }

    public function test_settings_show_the_verification_state(): void
    {
        $seller = $this->seller();
        $seller->forceFill(['legal_first_name' => 'Ján', 'legal_last_name' => 'Novák', 'address_city' => 'Bratislava'])->save();

        $this->actingAs($seller)->get(route('user.settings', $seller))
            ->assertOk()
            ->assertSee('Overenie a platby')
            ->assertSee('Overené')
            ->assertSee('Ján Novák')
            ->assertSee('IBAN •••• 7541');
    }

    public function test_settings_tell_an_unactivated_seller_that_selling_needs_no_verification(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('user.settings', $user))
            ->assertOk()
            ->assertSee('Neaktivované')
            ->assertSee('Predávať môžeš aj bez overenia');
    }

    private function fillActivation(Testable $component): Testable
    {
        return $component
            ->set('firstName', 'Ján')
            ->set('lastName', 'Novák')
            ->set('birthDate', '1990-05-17')
            ->set('addressLine1', 'Hlavná 12')
            ->set('city', 'Dunajská Streda')
            ->set('postalCode', '929 01');
    }
}
