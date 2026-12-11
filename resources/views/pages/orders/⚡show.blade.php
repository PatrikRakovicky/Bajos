<?php

use App\Enums\OrderStatus;
use App\Exceptions\EscrowException;
use App\Models\Order;
use App\Services\EscrowService;
use App\Services\Payments\PaymentGatewayException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] #[Title('Objednávka')] class extends Component {
    #[Locked]
    public int $orderId;

    public string $trackingCode = '';

    public string $disputeReason = '';

    #[Url(as: 'checkout', except: '')]
    public string $checkoutResult = '';

    public function mount(Order $order): void
    {
        $user = auth()->user();

        $this->authorize('view', $order);

        $this->orderId = $order->id;

        if ($order->status === OrderStatus::Pending && $this->checkoutResult === 'success') {
            $this->syncWithStripe(app(EscrowService::class));
        }

        $user->unreadNotifications()->where('data->order_id', $order->id)->update(['read_at' => now()]);
    }

    #[Computed]
    public function order(): Order
    {
        return Order::with(['buyer:id,username', 'seller:id,username', 'product:id,slug'])->findOrFail($this->orderId);
    }

    #[Computed]
    public function isBuyer(): bool
    {
        return $this->order->isBuyer(auth()->user());
    }

    #[Computed]
    public function isSeller(): bool
    {
        return $this->order->isSeller(auth()->user());
    }

    public function syncWithStripe(EscrowService $escrow): void
    {
        try {
            $escrow->syncCheckout($this->order);
        } catch (PaymentGatewayException $e) {
            report($e);
        }

        unset($this->order);
    }

    public function ship(EscrowService $escrow): void
    {
        $this->validate(['trackingCode' => ['nullable', 'string', 'max:100']]);

        $this->act(fn () => $escrow->ship($this->order, auth()->user(), $this->trackingCode), 'Označené ako odoslané. Peniaze dostaneš, keď kupujúci potvrdí doručenie.');

        $this->reset('trackingCode');
    }

    public function confirm(EscrowService $escrow): void
    {
        $this->act(fn () => $escrow->confirm($this->order, auth()->user()), 'Ďakujeme! Peniaze posielame predajcovi.');
    }

    public function dispute(EscrowService $escrow): void
    {
        $this->validate(['disputeReason' => ['required', 'string', 'min:10', 'max:2000']], [
            'disputeReason.required' => 'Opíš, aký je problém.',
            'disputeReason.min' => 'Opíš problém aspoň niekoľkými slovami (min. 10 znakov).',
        ]);

        $this->act(fn () => $escrow->dispute($this->order, auth()->user(), $this->disputeReason), 'Problém je nahlásený. Predajca nedostane peniaze, kým to neposúdime.');

        $this->reset('disputeReason');
    }

    public function cancel(EscrowService $escrow): void
    {
        $this->act(fn () => $escrow->cancel($this->order, auth()->user()), 'Objednávka je zrušená a peniaze sa vracajú kupujúcemu na kartu.');
    }

    private function act(callable $action, string $success): void
    {
        try {
            $action();
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', title: 'Nedá sa', message: $e->getMessage());
            unset($this->order);

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('wirekit-toast', variant: 'danger', title: 'Niečo sa pokazilo', message: 'Skús to prosím o chvíľu znova.');

            return;
        }

        unset($this->order);
        $this->dispatch('wirekit-toast', variant: 'success', message: $success);
    }
};
?>

@placeholder
<x-wirekit::container max="lg" class="py-8 sm:py-10">
    <x-skeleton.page class="flex flex-col gap-8">
        <div class="flex flex-col gap-2">
            <x-skeleton.block class="h-4 w-32" />
            <x-skeleton.block class="h-9 w-72 max-w-full" />
            <x-skeleton.block class="h-6 w-24" rounded="full" />
        </div>
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="p-6">
                <div class="flex items-center justify-between gap-2">
                    @for ($i = 0; $i < 4; $i++)
                        <div class="flex flex-1 flex-col items-center gap-2">
                            <x-skeleton.block class="size-8" rounded="full" />
                            <x-skeleton.block class="h-3 w-16" />
                        </div>
                    @endfor
                </div>
            </x-wirekit::card.body>
        </x-wirekit::card>
        @for ($card = 0; $card < 2; $card++)
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="flex flex-col gap-4 p-6">
                    <x-skeleton.block class="h-6 w-32" />
                    @for ($i = 0; $i < 4; $i++)
                        <div class="flex justify-between gap-4">
                            <x-skeleton.block class="h-4 w-32" />
                            <x-skeleton.block class="h-4 w-20" />
                        </div>
                    @endfor
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endfor
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

@php
    $order = $this->order;

    $steps = [
        ['label' => 'Zaplatené', 'description' => 'Peniaze sú v ochrane'],
        ['label' => 'Odoslané', 'description' => 'Tovar je na ceste'],
        ['label' => 'Potvrdené', 'description' => 'Kupujúci je spokojný'],
        ['label' => 'Vyplatené', 'description' => 'V peňaženke predajcu'],
    ];
    $currentStep = match ($order->status) {
        OrderStatus::Pending => 1,
        OrderStatus::Paid => 2,
        OrderStatus::Shipped, OrderStatus::Disputed => 3,
        OrderStatus::Releasing => 4,
        OrderStatus::Completed => 5,
        default => null,
    };
@endphp

<x-wirekit::container max="lg" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::stack gap="sm" align="start">
            <x-wirekit::link href="{{ route('orders.index', ['tab' => $this->isSeller ? 'sales' : 'purchases']) }}" wire:navigate>
                ← Moje objednávky
            </x-wirekit::link>
            <x-wirekit::row gap="sm" align="center" class="flex-wrap">
                <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">
                    Objednávka {{ $order->number }}
                </x-wirekit::heading>
                <x-wirekit::badge :intent="$order->status->color()">{{ $order->status->label() }}</x-wirekit::badge>
            </x-wirekit::row>
            <x-wirekit::text intent="muted">
                @if ($order->product)
                    <x-wirekit::link href="{{ route('product.show', $order->product) }}" wire:navigate>{{ $order->product_name }}</x-wirekit::link>
                @else
                    {{ $order->product_name }}
                @endif
            </x-wirekit::text>
        </x-wirekit::stack>

        @if ($currentStep !== null)
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::stepper :steps="$steps" :current="$currentStep" aria-label="Priebeh objednávky" />
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @switch($order->status)
            @case(OrderStatus::Pending)
                <div wire:poll.3s="syncWithStripe">
                    <x-wirekit::alert intent="info" title="Čakáme na potvrdenie platby">
                        <x-wirekit::stack gap="sm" align="start">
                            <x-wirekit::row gap="xs" align="center">
                                <x-wirekit::spinner size="sm" />
                                <span>Stripe nám o platbe dá vedieť o pár sekúnd. Táto stránka sa obnoví sama.</span>
                            </x-wirekit::row>
                            @if ($this->isBuyer && $order->canResumeCheckout())
                                <x-wirekit::button size="sm" surface="outline" href="{{ $order->checkout_url }}">
                                    Ešte som nezaplatil, pokračovať na platbu
                                </x-wirekit::button>
                            @endif
                        </x-wirekit::stack>
                    </x-wirekit::alert>
                </div>
            @break

            @case(OrderStatus::Expired)
                <x-wirekit::alert intent="neutral" title="Platba nebola dokončená">
                    Nič sa neúčtovalo. Ak inzerát stále chceš, môžeš ho kúpiť znova.
                </x-wirekit::alert>
            @break

            @case(OrderStatus::Paid)
                @if ($this->isBuyer)
                    <x-wirekit::alert intent="success" title="Platba prijatá">
                        Platbu bezpečne drží Stripe. Predajca má čas do {{ $order->shipDeadline()->format('j. n. Y') }}, aby tovar odoslal.
                        Ak to nestihne, dostaneš všetko späť.
                    </x-wirekit::alert>
                @elseif ($this->isSeller && ! auth()->user()->hasActiveBalance())
                    <x-wirekit::alert intent="warning" title="Predal si to! Aktivuj si peňaženku">
                        <x-wirekit::stack gap="sm" align="start">
                            <span>
                                Kupujúci zaplatil. Aby ti mohli prísť peniaze, aktivuj si peňaženku (meno, dátum narodenia,
                                adresa a IBAN) a potom tovar odošli do {{ $order->shipDeadline()->format('j. n. Y') }}.
                                Inak sa objednávka zruší a kupujúci dostane peniaze späť.
                            </span>
                            <x-wirekit::button intent="primary" size="sm" href="{{ route('wallet') }}" wire:navigate>Aktivovať peňaženku</x-wirekit::button>
                        </x-wirekit::stack>
                    </x-wirekit::alert>
                @elseif ($this->isSeller)
                    <x-wirekit::alert intent="warning" title="Odošli tovar">
                        Kupujúci zaplatil. Odošli tovar do {{ $order->shipDeadline()->format('j. n. Y') }},
                        inak sa objednávka zruší a kupujúcemu sa peniaze vrátia.
                    </x-wirekit::alert>
                @endif
            @break

            @case(OrderStatus::Shipped)
                @if ($this->isBuyer)
                    <x-wirekit::alert intent="info" title="Skontroluj tovar">
                        Predajca ešte nedostal peniaze. Keď je všetko v poriadku, potvrď to. Ak nie, nahlás problém.
                        Ak nespravíš nič, predajca dostane peniaze automaticky {{ $order->auto_release_at?->format('j. n. Y') }}.
                    </x-wirekit::alert>
                @elseif ($this->isSeller)
                    <x-wirekit::alert intent="info" title="Tovar je na ceste">
                        Peniaze dostaneš, keď kupujúci potvrdí doručenie, alebo automaticky {{ $order->auto_release_at?->format('j. n. Y') }}.
                    </x-wirekit::alert>
                @endif
            @break

            @case(OrderStatus::Disputed)
                <x-wirekit::alert intent="warning" title="Platba je pozastavená">
                    Kupujúci nahlásil problém. Rozhodne admin a peniaze dostane kupujúci alebo predajca.
                </x-wirekit::alert>
            @break

            @case(OrderStatus::Releasing)
                <x-wirekit::alert intent="info" title="Peniaze sa posielajú predajcovi">
                    @if ($this->isSeller)
                        Pripísanie do tvojej peňaženky sa ešte nepodarilo. Skontroluj
                        <x-wirekit::link href="{{ route('wallet') }}" wire:navigate>peňaženku</x-wirekit::link>,
                        skúsime to znova automaticky.
                    @else
                        Objednávka je uzavretá, prevod predajcovi práve prebieha.
                    @endif
                </x-wirekit::alert>
            @break

            @case(OrderStatus::Completed)
                @if ($this->isSeller)
                    <x-wirekit::alert intent="success" title="Peniaze máš v peňaženke">
                        Na bankový účet sa dajú vybrať zvyčajne do pár dní. Presný dátum uvidíš v
                        <x-wirekit::link href="{{ route('wallet') }}" wire:navigate>peňaženke</x-wirekit::link>.
                    </x-wirekit::alert>
                @endif
            @break
        @endswitch

        @if (auth()->user()->isAdmin() && $order->payout_error)
            <x-wirekit::alert intent="danger" title="Výplata zlyhala (vidí iba admin)">
                {{ $order->payout_error }}
            </x-wirekit::alert>
        @endif

        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.header class="px-6 pt-6">
                <x-wirekit::heading level="3" size="lg" weight="semibold">Zhrnutie</x-wirekit::heading>
            </x-wirekit::card.header>
            <x-wirekit::card.body class="p-6">
                <x-wirekit::data-list layout="summary">
                    <x-wirekit::data-list.item label="Kupujúci" :value="$order->buyer->username" />
                    <x-wirekit::data-list.item label="Predajca" :value="$order->seller->username" />
                    @if ($order->tracking_code)
                        <x-wirekit::data-list.item label="Sledovacie číslo" :value="$order->tracking_code" />
                    @endif
                    <x-wirekit::data-list.item label="Cena inzerátu">
                        <x-wirekit::price :amount="$order->price_cents" :currency="$order->currency" :minor-units="true" />
                    </x-wirekit::data-list.item>
                    @if ($this->isSeller && ! auth()->user()->isAdmin())
                        @if ($order->seller_amount_cents < $order->price_cents)
                            <x-wirekit::data-list.item label="Poplatok Bajos" emphasis="sub">
                                <x-wirekit::price :amount="$order->fee_cents" :currency="$order->currency" :minor-units="true" />
                            </x-wirekit::data-list.item>
                        @endif
                        <x-wirekit::data-list.item label="Dostaneš" emphasis="total">
                            <x-wirekit::price :amount="$order->seller_amount_cents" :currency="$order->currency" :minor-units="true" />
                        </x-wirekit::data-list.item>
                    @else
                        @if ($order->total_cents > $order->price_cents)
                            <x-wirekit::data-list.item label="Ochrana kupujúceho" emphasis="sub">
                                <x-wirekit::price :amount="$order->total_cents - $order->price_cents" :currency="$order->currency" :minor-units="true" />
                            </x-wirekit::data-list.item>
                        @endif
                        <x-wirekit::data-list.item label="Zaplatené spolu" emphasis="total">
                            <x-wirekit::price :amount="$order->total_cents" :currency="$order->currency" :minor-units="true" />
                        </x-wirekit::data-list.item>
                        @if (auth()->user()->isAdmin())
                            <x-wirekit::data-list.item label="Predajca dostane">
                                <x-wirekit::price :amount="$order->seller_amount_cents" :currency="$order->currency" :minor-units="true" />
                            </x-wirekit::data-list.item>
                        @endif
                    @endif
                </x-wirekit::data-list>
            </x-wirekit::card.body>
        </x-wirekit::card>

        @if ($order->paid_at)
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Priebeh</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::timeline>
                        <x-wirekit::timeline.item :time="$order->paid_at" title="Zaplatené">
                            Kupujúci zaplatil kartou cez Stripe.
                        </x-wirekit::timeline.item>

                        @if ($order->shipped_at)
                            <x-wirekit::timeline.item :time="$order->shipped_at" title="Odoslané">
                                {{ $order->tracking_code ? 'Sledovacie číslo: ' . $order->tracking_code : 'Predajca odoslal tovar.' }}
                            </x-wirekit::timeline.item>
                        @endif

                        @if ($order->disputed_at)
                            <x-wirekit::timeline.item intent="warning" :time="$order->disputed_at" title="Nahlásený problém">
                                {{ $order->dispute_reason }}
                            </x-wirekit::timeline.item>
                        @endif

                        @if ($order->resolved_at)
                            <x-wirekit::timeline.item :time="$order->resolved_at" title="Spor rozhodnutý">
                                {{ $order->resolution_note }}
                            </x-wirekit::timeline.item>
                        @endif

                        @if ($order->status === OrderStatus::Completed)
                            <x-wirekit::timeline.item intent="success" :time="$order->completed_at" title="Peniaze pripísané do peňaženky predajcu">
                                {{ $order->resolved_at ? null : $order->resolution_note }}
                            </x-wirekit::timeline.item>
                        @elseif ($order->status === OrderStatus::Refunded)
                            <x-wirekit::timeline.item :time="$order->resolved_at" title="Peniaze vrátené kupujúcemu">
                                Vrátené na kartu, ktorou kupujúci platil.
                            </x-wirekit::timeline.item>
                        @elseif ($order->status === OrderStatus::Cancelled)
                            <x-wirekit::timeline.item intent="danger" :time="$order->cancelled_at" title="Zrušené, peniaze vrátené">
                                {{ $order->resolution_note }}
                            </x-wirekit::timeline.item>
                        @endif
                    </x-wirekit::timeline>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @if ($this->isSeller && $order->canShip() && auth()->user()->hasActiveBalance())
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Označiť ako odoslané</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::form wire:submit="ship">
                    <x-wirekit::card.body class="p-6">
                        <x-wirekit::field label="Sledovacie číslo (nepovinné)" name="trackingCode">
                            <x-wirekit::input name="trackingCode" wire:model="trackingCode" />
                        </x-wirekit::field>
                    </x-wirekit::card.body>
                    <x-wirekit::card.footer class="px-6 pb-6">
                        <x-wirekit::button type="submit" intent="primary" loading-target="ship">Odoslal som to</x-wirekit::button>
                    </x-wirekit::card.footer>
                </x-wirekit::form>
            </x-wirekit::card>
        @endif

        @if ($this->isBuyer && $order->canConfirm())
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Prišiel ti tovar?</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::stack gap="md" align="start">
                        <x-wirekit::text intent="muted">
                            Potvrdením pošleme peniaze predajcovi do jeho peňaženky a nedá sa to vrátiť späť. Potvrď až keď tovar máš
                            v ruke a je v poriadku.
                        </x-wirekit::text>
                        <x-wirekit::button intent="success"
                            x-on:click="$dispatch('wirekit-alert-dialog-show', { name: 'confirm-release' })">
                            Všetko je v poriadku, zaplatiť predajcovi
                        </x-wirekit::button>
                    </x-wirekit::stack>
                </x-wirekit::card.body>
            </x-wirekit::card>

            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Niečo nie je v poriadku</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::form wire:submit="dispute">
                    <x-wirekit::card.body class="p-6">
                        <x-wirekit::field label="Aký je problém?" name="disputeReason"
                            hint="Min. 10 znakov. Predajca nedostane peniaze, kým to nerozhodne admin.">
                            <x-wirekit::textarea name="disputeReason" wire:model="disputeReason" rows="4" />
                        </x-wirekit::field>
                    </x-wirekit::card.body>
                    <x-wirekit::card.footer class="px-6 pb-6">
                        <x-wirekit::button type="submit" intent="danger" loading-target="dispute">Nahlásiť problém</x-wirekit::button>
                    </x-wirekit::card.footer>
                </x-wirekit::form>
            </x-wirekit::card>

            <x-wirekit::alert-dialog name="confirm-release" close-on-confirm>
                <x-wirekit::alert-dialog.title>Zaplatiť predajcovi?</x-wirekit::alert-dialog.title>
                <x-wirekit::alert-dialog.description>
                    Peniaze pošleme predajcovi. Tento krok sa nedá vrátiť späť.
                </x-wirekit::alert-dialog.description>
                <x-wirekit::alert-dialog.actions>
                    <x-wirekit::alert-dialog.cancel>
                        <x-wirekit::button intent="neutral" size="sm">Ešte nie</x-wirekit::button>
                    </x-wirekit::alert-dialog.cancel>
                    <x-wirekit::alert-dialog.confirm wire:click="confirm">
                        <x-wirekit::button intent="success" size="sm">Áno, zaplatiť</x-wirekit::button>
                    </x-wirekit::alert-dialog.confirm>
                </x-wirekit::alert-dialog.actions>
            </x-wirekit::alert-dialog>
        @endif

        @if ($order->canCancel() && ($this->isSeller || ($this->isBuyer && $order->isShipOverdue())))
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::heading level="3" size="lg" weight="semibold">Zrušiť objednávku</x-wirekit::heading>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-6">
                    <x-wirekit::text intent="muted">
                        {{ $this->isSeller ? 'Kupujúci dostane všetky peniaze späť na kartu a inzerát sa vráti do predaja.' : 'Predajca nestihol odoslať v lehote. Peniaze dostaneš celé späť na kartu.' }}
                    </x-wirekit::text>
                </x-wirekit::card.body>
                <x-wirekit::card.footer class="px-6 pb-6">
                    <x-wirekit::button intent="danger" surface="outline"
                        x-on:click="$dispatch('wirekit-alert-dialog-show', { name: 'confirm-cancel' })">
                        Zrušiť objednávku
                    </x-wirekit::button>
                </x-wirekit::card.footer>
            </x-wirekit::card>

            <x-wirekit::alert-dialog name="confirm-cancel" close-on-confirm>
                <x-wirekit::alert-dialog.title>Zrušiť objednávku?</x-wirekit::alert-dialog.title>
                <x-wirekit::alert-dialog.description>Kupujúci dostane všetky peniaze späť.</x-wirekit::alert-dialog.description>
                <x-wirekit::alert-dialog.actions>
                    <x-wirekit::alert-dialog.cancel>
                        <x-wirekit::button intent="neutral" size="sm">Ponechať</x-wirekit::button>
                    </x-wirekit::alert-dialog.cancel>
                    <x-wirekit::alert-dialog.confirm wire:click="cancel">
                        <x-wirekit::button intent="danger" size="sm">Zrušiť objednávku</x-wirekit::button>
                    </x-wirekit::alert-dialog.confirm>
                </x-wirekit::alert-dialog.actions>
            </x-wirekit::alert-dialog>
        @endif
    </x-wirekit::stack>
</x-wirekit::container>
