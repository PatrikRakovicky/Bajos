<?php

use App\Enums\OrderStatus;
use App\Exceptions\EscrowException;
use App\Models\Order;
use App\Services\EscrowService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] #[Title('Spory')] class extends Component {
    /** @var array<int, string> */
    public array $notes = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }

    #[Computed]
    public function orders()
    {
        return Order::query()
            ->where('status', OrderStatus::Disputed)
            ->with(['buyer:id,username', 'seller:id,username'])
            ->oldest('disputed_at')
            ->get();
    }

    #[Computed]
    public function stuckPayouts()
    {
        return Order::query()
            ->where('status', OrderStatus::Releasing)
            ->with(['seller:id,username,stripe_account_id'])
            ->oldest('updated_at')
            ->get();
    }

    public function retryPayout(int $orderId, EscrowService $escrow): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        try {
            $order = $escrow->retryPayout(Order::findOrFail($orderId), auth()->user());
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());

            return;
        }

        unset($this->stuckPayouts);

        $order->status === OrderStatus::Completed
            ? $this->dispatch('wirekit-toast', variant: 'success', message: 'Predajca dostal peniaze.')
            : $this->dispatch('wirekit-toast', variant: 'danger', title: 'Stále to nejde', message: $order->payout_error);
    }

    public function resolve(int $orderId, bool $refundBuyer, EscrowService $escrow): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);

        $note = trim($this->notes[$orderId] ?? '');

        try {
            $escrow->resolve(Order::findOrFail($orderId), auth()->user(), $refundBuyer, $note);
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('wirekit-toast', variant: 'danger', message: 'Niečo sa pokazilo. Skús to znova.');

            return;
        }

        unset($this->notes[$orderId], $this->orders, $this->stuckPayouts);
        $this->dispatch('wirekit-toast', variant: 'success', message: $refundBuyer ? 'Peniaze sa vracajú kupujúcemu.' : 'Peniaze sa posielajú predajcovi.');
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
        @for ($card = 0; $card < 2; $card++)
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="flex flex-col gap-4 p-6">
                    <x-skeleton.block class="h-6 w-44" />
                    <x-wirekit::skeleton.table :rows="3" :cols="5" />
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endfor
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

<x-wirekit::container max="lg" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::stack gap="xs">
            <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">Spory</x-wirekit::heading>
            <x-wirekit::text intent="muted">Objednávky, kde kupujúci nahlásil problém. Predajca nedostane peniaze, kým nerozhodneš. Chargebacky (reklamácie cez banku) rieš v Stripe.</x-wirekit::text>
        </x-wirekit::stack>

        @if ($this->stuckPayouts->isNotEmpty())
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::stack gap="xs">
                        <x-wirekit::heading level="2" size="lg" weight="semibold">Zaseknuté výplaty</x-wirekit::heading>
                        <x-wirekit::text size="sm" intent="muted">
                            Stripe odmietol prevod predajcovi. Skúšame to znova každých 15 minút; najčastejšie treba, aby predajca dokončil nastavenie v Stripe.
                        </x-wirekit::text>
                    </x-wirekit::stack>
                </x-wirekit::card.header>
                <x-wirekit::card.body class="p-2 sm:p-4">
                    <x-wirekit::table table-label="Zaseknuté výplaty">
                        <x-wirekit::table.head>
                            <x-wirekit::table.row>
                                <x-wirekit::table.th>Objednávka</x-wirekit::table.th>
                                <x-wirekit::table.th>Predajca</x-wirekit::table.th>
                                <x-wirekit::table.th hide-below="md">Chyba</x-wirekit::table.th>
                                <x-wirekit::table.th align="right">Suma</x-wirekit::table.th>
                                <x-wirekit::table.th align="right"><x-wirekit::visually-hidden>Akcia</x-wirekit::visually-hidden></x-wirekit::table.th>
                            </x-wirekit::table.row>
                        </x-wirekit::table.head>
                        <x-wirekit::table.body>
                            @foreach ($this->stuckPayouts as $order)
                                <x-wirekit::table.row wire:key="payout-{{ $order->id }}">
                                    <x-wirekit::table.td>
                                        <x-wirekit::link href="{{ route('orders.show', $order) }}" wire:navigate>{{ $order->number }}</x-wirekit::link>
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td>{{ $order->seller->username }}</x-wirekit::table.td>
                                    <x-wirekit::table.td hide-below="md">
                                        <x-wirekit::text size="sm" intent="muted">{{ $order->payout_error ?? 'Čaká na prvý pokus' }}</x-wirekit::text>
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td align="right">
                                        <x-wirekit::price :amount="$order->seller_amount_cents" :currency="$order->currency" :minor-units="true" />
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td align="right">
                                        <x-wirekit::button size="sm" surface="outline" wire:click="retryPayout({{ $order->id }})" loading>
                                            Skúsiť znova
                                        </x-wirekit::button>
                                    </x-wirekit::table.td>
                                </x-wirekit::table.row>
                            @endforeach
                        </x-wirekit::table.body>
                    </x-wirekit::table>
                </x-wirekit::card.body>
            </x-wirekit::card>
        @endif

        @forelse ($this->orders as $order)
            <x-wirekit::card surface="outline" class="rounded-3xl" wire:key="dispute-{{ $order->id }}">
                <x-wirekit::card.header class="px-6 pt-6">
                    <x-wirekit::row align="center" gap="md" class="flex-wrap">
                        <x-wirekit::heading level="3" size="lg" weight="semibold">
                            <x-wirekit::link href="{{ route('orders.show', $order) }}" wire:navigate>{{ $order->number }}</x-wirekit::link>
                            · {{ $order->product_name }}
                        </x-wirekit::heading>
                        <x-wirekit::price :amount="$order->total_cents" :currency="$order->currency" :minor-units="true" />
                    </x-wirekit::row>
                </x-wirekit::card.header>

                <x-wirekit::card.body class="p-6">
                    <x-wirekit::stack gap="md">
                        <x-wirekit::data-list layout="summary">
                            <x-wirekit::data-list.item label="Kupujúci" :value="$order->buyer->username" />
                            <x-wirekit::data-list.item label="Predajca" :value="$order->seller->username" />
                            <x-wirekit::data-list.item label="Nahlásené" :value="$order->disputed_at?->format('j. n. Y H:i')" />
                        </x-wirekit::data-list>

                        <x-wirekit::alert intent="warning" title="Dôvod sporu">
                            {{ $order->dispute_reason }}
                        </x-wirekit::alert>

                        <x-wirekit::field label="Poznámka k rozhodnutiu" name="notes.{{ $order->id }}"
                            hint="Uvidia ju obe strany.">
                            <x-wirekit::textarea name="notes.{{ $order->id }}" wire:model="notes.{{ $order->id }}" rows="3" />
                        </x-wirekit::field>
                    </x-wirekit::stack>
                </x-wirekit::card.body>

                <x-wirekit::card.footer class="px-6 pb-6">
                    <x-wirekit::row gap="sm" class="flex-wrap">
                        <x-wirekit::button intent="danger" wire:click="resolve({{ $order->id }}, true)" loading>
                            Vrátiť peniaze kupujúcemu
                        </x-wirekit::button>
                        <x-wirekit::button intent="success" wire:click="resolve({{ $order->id }}, false)" loading>
                            Vyplatiť predajcu
                        </x-wirekit::button>
                    </x-wirekit::row>
                </x-wirekit::card.footer>
            </x-wirekit::card>
        @empty
            <x-wirekit::empty-state icon="inbox" title="Žiadne otvorené spory" description="Momentálne nič nečaká na rozhodnutie." />
        @endforelse
    </x-wirekit::stack>
</x-wirekit::container>
