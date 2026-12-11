<?php

use App\Enums\OrderStatus;
use App\Enums\SellerAccountState;
use App\Exceptions\EscrowException;
use App\Models\Order;
use App\Rules\ValidIban;
use App\Services\Payments\PaymentGatewayException;
use App\Services\Payments\PendingFunds;
use App\Services\Payments\SellerBalance;
use App\Services\Payments\SellerIdentity;
use App\Services\SellerAccountService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] #[Title('Peňaženka')] class extends Component {
    public string $firstName = '';

    public string $lastName = '';

    public string $birthDate = '';

    public string $addressLine1 = '';

    public string $city = '';

    public string $postalCode = '';

    public string $iban = '';

    public bool $showBankForm = false;

    #[Url(as: 'overenie', except: '')]
    public string $verificationRetry = '';

    public bool $withdrawAfterBank = false;

    public function mount(): void
    {
        $seller = auth()->user();

        if ($seller->stripe_account_id && $seller->stripe_account_state !== SellerAccountState::Active) {
            try {
                $seller = app(SellerAccountService::class)->refresh($seller);
            } catch (PaymentGatewayException $e) {
                report($e);
            }
        }

        if ($this->verificationRetry === 'znova' && $seller->stripe_account_state === SellerAccountState::DocumentRequired) {
            $this->verify(app(SellerAccountService::class));

            return;
        }

        [$first, $last] = array_pad(preg_split('/\s+/', trim((string) $seller->username), 2), 2, '');
        $this->firstName = $seller->legal_first_name ?? $first;
        $this->lastName = $seller->legal_last_name ?? $last;
        $this->birthDate = $seller->birth_date ?? '';
        $this->addressLine1 = $seller->address_line1 ?? '';
        $this->city = $seller->address_city ?? $seller->location ?? '';
        $this->postalCode = $seller->address_postal_code ?? '';
    }

    #[Computed]
    public function seller()
    {
        return auth()->user()->fresh();
    }

    #[Computed]
    public function balance(): ?SellerBalance
    {
        try {
            return app(SellerAccountService::class)->balance($this->seller);
        } catch (PaymentGatewayException $e) {
            report($e);

            return null;
        }
    }

    /** @return list<PendingFunds> */
    #[Computed]
    public function pendingFunds(): array
    {
        try {
            return app(SellerAccountService::class)->pendingFunds($this->seller);
        } catch (PaymentGatewayException $e) {
            report($e);

            return [];
        }
    }

    /** @return list<array{label: string, description: string}> */
    #[Computed]
    public function setupSteps(): array
    {
        $state = $this->seller->stripe_account_id ? $this->seller->stripe_account_state : null;

        return [
            ['label' => 'Tvoje údaje', 'description' => match ($state) {
                null, SellerAccountState::Incomplete => 'Meno, dátum narodenia a adresa',
                SellerAccountState::Failed => 'Treba ich opraviť',
                default => 'Odoslané',
            }],
            ['label' => 'Overenie', 'description' => match ($state) {
                SellerAccountState::Verifying => 'Práve prebieha',
                SellerAccountState::DocumentRequired => 'Treba doklad totožnosti',
                SellerAccountState::Active => 'Hotovo',
                default => 'Zvyčajne pár minút',
            }],
            ['label' => 'Bankový účet', 'description' => filled($this->seller->bank_last4) ? 'Pridaný' : 'Stačí pri prvom výbere'],
        ];
    }

    /** The wallet step the seller is on, or null when there is nothing left to set up. */
    #[Computed]
    public function setupStep(): ?int
    {
        return match ($this->seller->stripe_account_id ? $this->seller->stripe_account_state : null) {
            null, SellerAccountState::Incomplete, SellerAccountState::Failed => 1,
            SellerAccountState::Verifying, SellerAccountState::DocumentRequired => 2,
            SellerAccountState::Active => filled($this->seller->bank_last4) ? null : 3,
            SellerAccountState::Rejected => null,
        };
    }

    /** Why the seller can't withdraw right now, or null when they can. */
    #[Computed]
    public function withdrawHint(): ?string
    {
        return match (true) {
            ! $this->balance || $this->balance->availableCents > 0 => null,
            $this->pendingFunds !== [] => 'Vybrať sa dá od '.$this->pendingFunds[0]->availableOn->format('j. n. Y').'.',
            $this->balance->pendingCents > 0 => 'Peniaze sa ešte uvoľňujú, zvyčajne to trvá pár dní.',
            $this->protectedCents > 0 => 'Čakáme, kým kupujúci potvrdí doručenie.',
            default => 'Zatiaľ tu nemáš nič na výber.',
        };
    }

    public function nextStep(Order $order): ?string
    {
        return match ($order->status) {
            OrderStatus::Paid => 'Odošli tovar do '.$order->shipDeadline()?->format('j. n. Y').'.',
            OrderStatus::Shipped => 'Čaká na potvrdenie kupujúcim, inak sa peniaze uvoľnia '.$order->auto_release_at?->format('j. n. Y').'.',
            OrderStatus::Disputed => 'Spor posudzuje admin.',
            OrderStatus::Releasing => 'Peniaze ti posielame do peňaženky.',
            OrderStatus::Completed => 'Peniaze prišli do peňaženky.',
            default => null,
        };
    }

    /** @return list<\App\Services\Payments\SellerPayout> */
    #[Computed]
    public function withdrawals(): array
    {
        try {
            return app(SellerAccountService::class)->payouts($this->seller);
        } catch (PaymentGatewayException $e) {
            report($e);

            return [];
        }
    }

    #[Computed]
    public function protectedCents(): int
    {
        return (int) Order::query()->where('seller_id', auth()->id())->whereIn('status', OrderStatus::held())->sum('seller_amount_cents');
    }

    #[Computed]
    public function waitingSales()
    {
        return Order::query()->where('seller_id', auth()->id())->where('status', OrderStatus::Paid)->oldest('paid_at')->get();
    }

    #[Computed]
    public function sales()
    {
        return Order::query()
            ->where('seller_id', auth()->id())
            ->whereIn('status', [...OrderStatus::held(), OrderStatus::Completed])
            ->latest('id')
            ->limit(20)
            ->get();
    }

    public function activate(SellerAccountService $sellers): void
    {
        $this->firstName = trim($this->firstName);
        $this->lastName = trim($this->lastName);

        try {
            $this->validate([
                'firstName' => ['required', 'string', 'max:60'],
                'lastName' => ['required', 'string', 'max:60'],
                'birthDate' => ['required', 'date', 'after:1900-01-01', 'before_or_equal:'.now()->subYears(18)->toDateString()],
                'addressLine1' => ['required', 'string', 'max:100'],
                'city' => ['required', 'string', 'max:60'],
                'postalCode' => ['required', 'regex:/^\d{3}\s?\d{2}$/'],
            ], [
                'birthDate.before_or_equal' => 'Peňaženku si môžeš aktivovať od 18 rokov.',
                'postalCode.regex' => 'PSČ má 5 číslic, napríklad 929 01.',
            ]);
        } catch (ValidationException $e) {
            $this->dispatch('wirekit:focus-invalid');

            throw $e;
        }

        $identity = new SellerIdentity(
            firstName: $this->firstName,
            lastName: $this->lastName,
            birthDate: CarbonImmutable::parse($this->birthDate),
            addressLine1: trim($this->addressLine1),
            city: trim($this->city),
            postalCode: str_replace(' ', '', $this->postalCode),
            country: config('marketplace.seller_country'),
        );

        try {
            $seller = $sellers->activate(auth()->user(), $identity, (string) request()->ip());
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());

            return;
        }

        $this->forget();

        $this->dispatch('wirekit-toast', ...match ($seller->stripe_account_state) {
            SellerAccountState::Active => ['variant' => 'success', 'title' => 'Peňaženka je aktívna', 'message' => 'Peniaze z predajov ti prídu sem.'],
            SellerAccountState::Failed => ['variant' => 'danger', 'message' => 'Údaje sa nepodarilo overiť. Skontroluj ich podľa občianskeho preukazu.'],
            SellerAccountState::DocumentRequired => ['variant' => 'warning', 'message' => 'Ešte potrebujeme fotku dokladu totožnosti.'],
            default => ['variant' => 'info', 'message' => 'Údaje overujeme. Zvyčajne to trvá pár minút.'],
        });
    }

    public function openBankForm(): void
    {
        $this->showBankForm = true;
    }

    public function saveBankAccount(SellerAccountService $sellers): void
    {
        $this->validate([
            'iban' => ['required', 'string', new ValidIban()],
        ], [], ['iban' => 'IBAN']);

        try {
            $sellers->addBankAccount(auth()->user(), $this->iban, $this->seller->legal_name ?: $this->seller->username);
        } catch (EscrowException $e) {
            $this->addError('iban', $e->getMessage());

            return;
        }

        $this->reset('iban', 'showBankForm');
        $this->forget();

        if ($this->withdrawAfterBank) {
            $this->withdrawAfterBank = false;
            $this->withdraw($sellers);

            return;
        }

        $this->dispatch('wirekit-toast', variant: 'success', message: 'Bankový účet je uložený.');
    }

    public function verify(SellerAccountService $sellers): void
    {
        try {
            $this->redirect($sellers->verificationUrl(auth()->user()));
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());
        }
    }

    public function withdraw(SellerAccountService $sellers): void
    {
        if ($this->seller->hasActiveBalance() && blank($this->seller->bank_last4)) {
            $this->withdrawAfterBank = true;
            $this->openBankForm();

            return;
        }

        try {
            $payout = $sellers->withdrawAll(auth()->user());
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());

            return;
        }

        $this->forget();
        $this->dispatch('wirekit-toast', variant: 'success', title: 'Výber odoslaný',
            message: number_format($payout->amountCents / 100, 2, ',', ' ').' € príde na tvoj účet približne '.$payout->arrivalDate->format('j. n. Y').'.');
    }

    public function refreshStatus(SellerAccountService $sellers): void
    {
        $previous = auth()->user()->stripe_account_state;

        try {
            $seller = $sellers->refresh(auth()->user());

            if ($previous !== SellerAccountState::Active && $seller->stripe_account_state === SellerAccountState::Active) {
                $this->dispatch('wirekit-toast', variant: 'success', title: 'Overenie je hotové', message: 'Peňaženka je aktívna.');
            }
        } catch (PaymentGatewayException $e) {
            report($e);
            $this->dispatch('wirekit-toast', variant: 'warning', message: 'Stav sa nepodarilo overiť. Skús to o chvíľu.');
        }

        $this->forget();
    }

    private function forget(): void
    {
        unset($this->seller, $this->balance, $this->pendingFunds, $this->setupSteps, $this->setupStep, $this->withdrawHint, $this->withdrawals);
    }
};
?>

@placeholder
<x-wirekit::container max="lg" class="py-8 sm:py-10">
    <x-skeleton.page class="flex flex-col gap-8">
        <div class="flex flex-col gap-2">
            <x-skeleton.block class="h-9 w-64 max-w-full" />
            <x-skeleton.block class="h-4 w-80 max-w-full" />
        </div>
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="flex flex-col gap-6 p-6">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex flex-col gap-2">
                        <x-skeleton.block class="h-4 w-32" />
                        <x-skeleton.block class="h-10 w-40" />
                    </div>
                    <x-skeleton.block class="h-12 w-40" />
                </div>
                <x-skeleton.block class="h-px w-full" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    @for ($i = 0; $i < 2; $i++)
                        <div class="flex flex-col gap-2">
                            <x-skeleton.block class="h-4 w-36" />
                            <x-skeleton.block class="h-6 w-24" />
                            <x-skeleton.block class="h-3 w-56 max-w-full" />
                        </div>
                    @endfor
                </div>
            </x-wirekit::card.body>
        </x-wirekit::card>
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="flex flex-col gap-4 p-6">
                <x-skeleton.block class="h-6 w-28" />
                <x-wirekit::skeleton.table :rows="4" :cols="4" />
            </x-wirekit::card.body>
        </x-wirekit::card>
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

@php
    $seller = $this->seller;
    $state = $seller->stripe_account_id ? $seller->stripe_account_state : null;
    $currency = config('marketplace.currency');
    $needsDetails = ! $seller->stripe_account_id || in_array($state, [SellerAccountState::Incomplete, SellerAccountState::Failed], true);
    $payoutStatus = [
        'pending' => ['Spracúva sa', 'info'],
        'in_transit' => ['Na ceste', 'primary'],
        'paid' => ['Pripísané', 'success'],
        'failed' => ['Zlyhalo', 'danger'],
        'canceled' => ['Zrušené', 'neutral'],
    ];
@endphp

<x-wirekit::container max="lg" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::stack gap="xs">
            <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">Peňaženka</x-wirekit::heading>
            <x-wirekit::text intent="muted">
                Sem prídu peniaze z tvojich predajov. Na bankový účet si ich vyberieš, kedy chceš.
            </x-wirekit::text>
        </x-wirekit::stack>

        @if (! $seller->hasActiveBalance() && $this->waitingSales->isNotEmpty())
            <x-wirekit::alert intent="warning" title="Máš predaj! Aktivuj si peňaženku">
                Kupujúci už zaplatil {{ $this->waitingSales->count() === 1 ? 'za ' . $this->waitingSales->first()->product_name : 'za ' . $this->waitingSales->count() . ' veci' }}.
                Aktivuj si peňaženku a odošli tovar do {{ $this->waitingSales->first()->shipDeadline()->format('j. n. Y') }},
                inak sa objednávka zruší a kupujúci dostane peniaze späť.
            </x-wirekit::alert>
        @endif

        @if ($verificationRetry === 'hotovo' && $state === SellerAccountState::Active)
            <x-wirekit::alert intent="success" title="Overenie je hotové">
                Tvoja totožnosť je overená a peňaženka je aktívna.
            </x-wirekit::alert>
        @endif

        @if ($this->setupStep !== null)
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::stack gap="lg">
                        <x-wirekit::heading level="2" size="lg" weight="semibold">Nastavenie peňaženky</x-wirekit::heading>
                        <x-wirekit::stepper :steps="$this->setupSteps" :current="$this->setupStep" aria-label="Nastavenie peňaženky" />
                    </x-wirekit::stack>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @if ($seller->hasActiveBalance())
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::stack gap="lg">
                        <x-wirekit::row gap="md" align="center" justify="between" class="flex-wrap">
                            <x-wirekit::stack gap="xs">
                                <x-wirekit::text size="sm" intent="muted">Dostupné na výber</x-wirekit::text>
                                @if ($this->balance)
                                    <x-wirekit::price :amount="$this->balance->availableCents" :currency="$currency" :minor-units="true" size="xl" />
                                @else
                                    <x-wirekit::text intent="muted">Zostatok sa nepodarilo načítať.</x-wirekit::text>
                                @endif
                                @if ($this->withdrawHint)
                                    <x-wirekit::text size="sm" intent="muted" id="withdraw-hint">{{ $this->withdrawHint }}</x-wirekit::text>
                                @endif
                            </x-wirekit::stack>
                            <x-wirekit::button intent="primary" size="lg" wire:click="withdraw" loading-target="withdraw"
                                :aria-describedby="$this->withdrawHint ? 'withdraw-hint' : null"
                                :disabled="! $this->balance || $this->balance->availableCents < 1">
                                Vybrať na účet
                            </x-wirekit::button>
                        </x-wirekit::row>

                        <x-wirekit::divider />

                        <x-wirekit::grid cols="1 sm:2" gap="md">
                            <x-wirekit::stack gap="xs">
                                <x-wirekit::row gap="xs" align="center">
                                    <x-wirekit::icon name="clock" size="sm" />
                                    <x-wirekit::text size="sm" weight="semibold">Čoskoro dostupné</x-wirekit::text>
                                </x-wirekit::row>
                                <x-wirekit::price :amount="$this->balance?->pendingCents ?? 0" :currency="$currency" :minor-units="true" />
                                @forelse ($this->pendingFunds as $funds)
                                    <x-wirekit::text size="xs" intent="muted" wire:key="pending-{{ $funds->availableOn->toDateString() }}">
                                        <x-wirekit::price :amount="$funds->amountCents" :currency="$currency" :minor-units="true" size="sm" />
                                        od {{ $funds->availableOn->format('j. n. Y') }}
                                    </x-wirekit::text>
                                @empty
                                    <x-wirekit::text size="xs" intent="muted">Po predaji sa peniaze uvoľnia na výber o pár dní.</x-wirekit::text>
                                @endforelse
                            </x-wirekit::stack>
                            <x-wirekit::stack gap="xs">
                                <x-wirekit::row gap="xs" align="center">
                                    <x-wirekit::icon name="shield-check" size="sm" />
                                    <x-wirekit::text size="sm" weight="semibold">V ochrane kupujúceho</x-wirekit::text>
                                </x-wirekit::row>
                                <x-wirekit::price :amount="$this->protectedCents" :currency="$currency" :minor-units="true" />
                                <x-wirekit::text size="xs" intent="muted">Prídu do peňaženky, keď kupujúci potvrdí, že je všetko v poriadku.</x-wirekit::text>
                            </x-wirekit::stack>
                        </x-wirekit::grid>

                        <x-wirekit::divider />

                        @if ($showBankForm)
                            <form wire:submit="saveBankAccount">
                                <x-wirekit::stack gap="md">
                                    <x-wirekit::stack gap="xs">
                                        <x-wirekit::text weight="semibold">{{ $seller->bank_last4 ? 'Zmeniť bankový účet' : 'Kam ti máme poslať peniaze?' }}</x-wirekit::text>
                                        <x-wirekit::text size="sm" intent="muted">Účet musí byť na tvoje meno: {{ $seller->legal_name ?: $seller->username }}.</x-wirekit::text>
                                    </x-wirekit::stack>
                                    <x-wirekit::input label="IBAN" wire:model="iban" placeholder="SK31 1200 0000 1987 4263 7541"
                                        mono autocomplete="off" :error="$errors->first('iban')" required />
                                    <x-wirekit::row gap="sm">
                                        <x-wirekit::button type="submit" intent="primary" loading-target="saveBankAccount">
                                            {{ $withdrawAfterBank ? 'Uložiť a vybrať' : 'Uložiť účet' }}
                                        </x-wirekit::button>
                                        <x-wirekit::button type="button" intent="neutral" surface="ghost"
                                            wire:click="$set('showBankForm', false)">Zrušiť</x-wirekit::button>
                                    </x-wirekit::row>
                                </x-wirekit::stack>
                            </form>
                        @else
                            <x-wirekit::row gap="sm" align="center" justify="between" class="flex-wrap">
                                <x-wirekit::row gap="sm" align="center">
                                    <x-wirekit::icon name="building" size="sm" />
                                    <x-wirekit::text size="sm">
                                        {{ $seller->bank_last4 ? 'IBAN •••• ' . $seller->bank_last4 : 'Bankový účet pridáš pri prvom výbere.' }}
                                    </x-wirekit::text>
                                </x-wirekit::row>
                                <x-wirekit::button size="sm" surface="link" wire:click="openBankForm">
                                    {{ $seller->bank_last4 ? 'Zmeniť' : 'Pridať teraz' }}
                                </x-wirekit::button>
                            </x-wirekit::row>
                        @endif
                    </x-wirekit::stack>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @if (! $seller->hasActiveBalance() || in_array($state, [SellerAccountState::Failed, SellerAccountState::DocumentRequired, SellerAccountState::Incomplete, SellerAccountState::Verifying], true))
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="p-6">
                    @if ($state === SellerAccountState::Rejected)
                        <x-wirekit::alert intent="danger" title="Peňaženku sa nedá aktivovať">
                            Overenie bolo zamietnuté, takže ti nemôžeme posielať peniaze. Ak ide o omyl, napíš nám.
                        </x-wirekit::alert>
                    @elseif ($state === SellerAccountState::DocumentRequired)
                        <x-wirekit::stack gap="md" align="start">
                            @if ($verificationRetry === 'hotovo')
                                <div class="w-full" wire:poll.10s="refreshStatus">
                                    <x-wirekit::alert intent="info" title="Overenie ešte nie je dokončené">
                                        Ak si doklad práve nahral, kontrola môže chvíľu trvať a stránka sa obnoví sama.
                                        Ak si ho nenahral, pokračuj tlačidlom nižšie.
                                    </x-wirekit::alert>
                                </div>
                            @endif
                            <x-wirekit::row gap="sm" align="start">
                                <x-wirekit::icon-tile icon="badge" />
                                <x-wirekit::stack gap="xs">
                                    <x-wirekit::text weight="semibold">Over svoju totožnosť</x-wirekit::text>
                                    <x-wirekit::text size="sm" intent="muted">
                                        Údaje sa nepodarilo overiť automaticky, takže ešte potrebujeme fotku dokladu totožnosti.
                                        Overenie prebehne na zabezpečenej stránke nášho platobného partnera Stripe a zaberie asi minútu.
                                        Ak je fotka nečitateľná, povie ti to hneď na mieste.
                                    </x-wirekit::text>
                                </x-wirekit::stack>
                            </x-wirekit::row>
                            <x-wirekit::button intent="primary" wire:click="verify" loading-target="verify">
                                <x-slot:iconLeft><x-wirekit::icon name="shield-check" size="sm" /></x-slot:iconLeft>
                                Overiť totožnosť
                            </x-wirekit::button>
                        </x-wirekit::stack>
                    @elseif ($needsDetails)
                        <form wire:submit="activate" novalidate>
                            <x-wirekit::stack gap="md">
                                @if ($state === SellerAccountState::Failed)
                                    <x-wirekit::alert intent="danger" title="Údaje sa nepodarilo overiť">
                                        Skontroluj meno, dátum narodenia a adresu presne podľa občianskeho preukazu.
                                    </x-wirekit::alert>
                                @endif

                                <x-wirekit::row gap="sm" align="start">
                                    <x-wirekit::icon-tile icon="coins" />
                                    <x-wirekit::stack gap="xs">
                                        <x-wirekit::text weight="semibold">Aktivuj si peňaženku</x-wirekit::text>
                                        <x-wirekit::text size="sm" intent="muted">
                                            Aby ti mohli prísť peniaze z predaja, zákon vyžaduje overiť, kto si. Stačí meno,
                                            dátum narodenia a adresa, žiadna firma ani živnosť. Bankový účet zadáš až pri výbere.
                                        </x-wirekit::text>
                                    </x-wirekit::stack>
                                </x-wirekit::row>

                                <x-wirekit::grid cols="1 sm:2" gap="md">
                                    <x-wirekit::input label="Meno" wire:model="firstName" autocomplete="given-name"
                                        :error="$errors->first('firstName')" required />
                                    <x-wirekit::input label="Priezvisko" wire:model="lastName" autocomplete="family-name"
                                        :error="$errors->first('lastName')" required />
                                </x-wirekit::grid>

                                <x-wirekit::input label="Dátum narodenia" type="date" wire:model="birthDate" autocomplete="bday"
                                    max="{{ now()->subYears(18)->toDateString() }}" :error="$errors->first('birthDate')" required />

                                <x-wirekit::input label="Ulica a číslo" wire:model="addressLine1" autocomplete="address-line1"
                                    placeholder="Hlavná 12" :error="$errors->first('addressLine1')" required />

                                <x-wirekit::grid cols="1 sm:2" gap="md">
                                    <x-wirekit::input label="Mesto" wire:model="city" autocomplete="address-level2"
                                        :error="$errors->first('city')" required />
                                    <x-wirekit::input label="PSČ" wire:model="postalCode" autocomplete="postal-code" inputmode="numeric"
                                        placeholder="929 01" :error="$errors->first('postalCode')" required />
                                </x-wirekit::grid>

                                <x-wirekit::row gap="sm" class="flex-wrap">
                                    <x-wirekit::button type="submit" intent="primary" loading-target="activate">
                                        {{ $state === SellerAccountState::Failed ? 'Odoslať opravené údaje' : 'Aktivovať peňaženku' }}
                                    </x-wirekit::button>
                                </x-wirekit::row>

                                <x-wirekit::text size="xs" intent="muted">
                                    Kliknutím súhlasíš s podmienkami predaja Bajoš a so
                                    <a href="https://stripe.com/legal/connect-account" target="_blank" rel="noopener" class="underline">zmluvou Stripe o pripojenom účte</a>.
                                    Údaje overuje a peniaze drží náš platobný partner Stripe.
                                </x-wirekit::text>
                            </x-wirekit::stack>
                        </form>
                    @else
                        <x-wirekit::stack gap="md" align="start" wire:poll.5s="refreshStatus">
                            <x-wirekit::alert intent="info" title="Overujeme tvoje údaje">
                                Zvyčajne to trvá pár sekúnd až minút a nemusíš nič robiť. Stránka sa obnoví sama a keď overenie skončí, dáme ti vedieť.
                            </x-wirekit::alert>
                            <x-wirekit::button surface="outline" intent="neutral" wire:click="refreshStatus" loading-target="refreshStatus">Obnoviť stav</x-wirekit::button>
                        </x-wirekit::stack>
                    @endif
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @if (count($this->withdrawals))
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Výbery na účet</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-2 sm:p-4">
                    <x-wirekit::table table-label="Výbery na účet">
                        <x-wirekit::table.head>
                            <x-wirekit::table.row>
                                <x-wirekit::table.th>Dátum</x-wirekit::table.th>
                                <x-wirekit::table.th>Stav</x-wirekit::table.th>
                                <x-wirekit::table.th hide-below="md">Pripísanie</x-wirekit::table.th>
                                <x-wirekit::table.th align="right">Suma</x-wirekit::table.th>
                            </x-wirekit::table.row>
                        </x-wirekit::table.head>
                        <x-wirekit::table.body>
                            @foreach ($this->withdrawals as $payout)
                                @php([$label, $intent] = $payoutStatus[$payout->status] ?? [$payout->status, 'neutral'])
                                <x-wirekit::table.row wire:key="payout-{{ $payout->id }}">
                                    <x-wirekit::table.td>{{ $payout->createdAt->format('j. n. Y') }}</x-wirekit::table.td>
                                    <x-wirekit::table.td><x-wirekit::badge :intent="$intent" size="sm">{{ $label }}</x-wirekit::badge></x-wirekit::table.td>
                                    <x-wirekit::table.td hide-below="md">{{ $payout->arrivalDate->format('j. n. Y') }}</x-wirekit::table.td>
                                    <x-wirekit::table.td align="right">
                                        <x-wirekit::price :amount="$payout->amountCents" :currency="$payout->currency" :minor-units="true" />
                                    </x-wirekit::table.td>
                                </x-wirekit::table.row>
                            @endforeach
                        </x-wirekit::table.body>
                    </x-wirekit::table>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @if ($this->sales->isEmpty())
            <x-wirekit::empty-state icon="inbox" title="Zatiaľ žiadne predaje"
                description="Pridaj inzerát. Keď ho niekto kúpi, peniaze ti prídu sem.">
                <x-wirekit::button href="{{ route('create.product') }}" wire:navigate>Pridať inzerát</x-wirekit::button>
            </x-wirekit::empty-state>
        @else
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Predaje</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-2 sm:p-4">
                    <x-wirekit::table table-label="Predaje">
                        <x-wirekit::table.head>
                            <x-wirekit::table.row>
                                <x-wirekit::table.th>Objednávka</x-wirekit::table.th>
                                <x-wirekit::table.th hide-below="md">Inzerát</x-wirekit::table.th>
                                <x-wirekit::table.th>Stav</x-wirekit::table.th>
                                <x-wirekit::table.th align="right">Dostaneš</x-wirekit::table.th>
                            </x-wirekit::table.row>
                        </x-wirekit::table.head>
                        <x-wirekit::table.body>
                            @foreach ($this->sales as $order)
                                <x-wirekit::table.row wire:key="sale-{{ $order->id }}">
                                    <x-wirekit::table.td>
                                        <x-wirekit::link href="{{ route('orders.show', $order) }}" wire:navigate>{{ $order->number }}</x-wirekit::link>
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td hide-below="md">{{ $order->product_name }}</x-wirekit::table.td>
                                    <x-wirekit::table.td>
                                        <x-wirekit::badge :intent="$order->status->color()" size="sm">{{ $order->status->label() }}</x-wirekit::badge>
                                        @if ($hint = $this->nextStep($order))
                                            <x-wirekit::text size="xs" intent="muted" class="mt-1">{{ $hint }}</x-wirekit::text>
                                        @endif
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td align="right">
                                        <x-wirekit::price :amount="$order->seller_amount_cents" :currency="$order->currency" :minor-units="true" />
                                    </x-wirekit::table.td>
                                </x-wirekit::table.row>
                            @endforeach
                        </x-wirekit::table.body>
                    </x-wirekit::table>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif
    </x-wirekit::stack>
</x-wirekit::container>
