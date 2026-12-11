<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] #[Title('Moje objednávky')] class extends Component {
    #[Url]
    public string $tab = 'purchases';

    public function select(string $tab): void
    {
        if (in_array($tab, ['purchases', 'sales'], true)) {
            $this->tab = $tab;
        }
    }

    #[Computed]
    public function orders()
    {
        $column = $this->tab === 'sales' ? 'seller_id' : 'buyer_id';

        $hidden = $this->tab === 'sales' ? [OrderStatus::Expired, OrderStatus::Pending] : [OrderStatus::Expired];

        return Order::query()
            ->where($column, auth()->id())
            ->whereNotIn('status', $hidden)
            ->with(['product:id,slug', 'buyer:id,username', 'seller:id,username'])
            ->latest()
            ->limit(50)
            ->get();
    }
};
?>

@placeholder
<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-skeleton.page class="flex flex-col gap-8">
        <div class="flex flex-col gap-2">
            <x-skeleton.block class="h-9 w-64 max-w-full" />
            <x-skeleton.block class="h-4 w-80 max-w-full" />
        </div>
        <div class="flex gap-2">
            <x-skeleton.block class="h-9 w-24" />
            <x-skeleton.block class="h-9 w-24" />
        </div>
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="p-4">
                <x-wirekit::skeleton.table :rows="6" :cols="5" />
            </x-wirekit::card.body>
        </x-wirekit::card>
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::stack gap="xs">
            <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">Moje objednávky</x-wirekit::heading>
            <x-wirekit::text intent="muted">Všetko, čo si kúpil a predal na Bajos. Peniaze z predajov nájdeš v <x-wirekit::link href="{{ route('wallet') }}" wire:navigate>peňaženke</x-wirekit::link>.</x-wirekit::text>
        </x-wirekit::stack>

        <x-wirekit::tabs.list label="Objednávky">
            <x-wirekit::tabs.tab :selected="$tab === 'purchases'" wire:click="select('purchases')">Nákupy</x-wirekit::tabs.tab>
            <x-wirekit::tabs.tab :selected="$tab === 'sales'" wire:click="select('sales')">Predaje</x-wirekit::tabs.tab>
        </x-wirekit::tabs.list>

        @if ($this->orders->isEmpty())
            <x-wirekit::empty-state icon="inbox"
                :title="$tab === 'sales' ? 'Zatiaľ nemáš žiadne predaje' : 'Zatiaľ nemáš žiadne nákupy'"
                :description="$tab === 'sales' ? 'Keď niekto kúpi tvoj inzerát, objaví sa tu.' : 'Veci, ktoré kúpiš, uvidíš tu.'">
                <x-wirekit::button href="{{ route('home') }}" wire:navigate>Prezrieť inzeráty</x-wirekit::button>
            </x-wirekit::empty-state>
        @else
            <x-wirekit::card surface="outline" class="rounded-3xl">
                <x-wirekit::card.body class="p-2 sm:p-4">
                    <x-wirekit::table hoverable :table-label="$tab === 'sales' ? 'Predaje' : 'Nákupy'">
                        <x-wirekit::table.head>
                            <x-wirekit::table.row>
                                <x-wirekit::table.th>Objednávka</x-wirekit::table.th>
                                <x-wirekit::table.th>Inzerát</x-wirekit::table.th>
                                <x-wirekit::table.th hide-below="md">{{ $tab === 'sales' ? 'Kupujúci' : 'Predajca' }}</x-wirekit::table.th>
                                <x-wirekit::table.th>Stav</x-wirekit::table.th>
                                <x-wirekit::table.th align="right">{{ $tab === 'sales' ? 'Dostaneš' : 'Spolu' }}</x-wirekit::table.th>
                            </x-wirekit::table.row>
                        </x-wirekit::table.head>
                        <x-wirekit::table.body>
                            @foreach ($this->orders as $order)
                                <x-wirekit::table.row wire:key="order-{{ $order->id }}">
                                    <x-wirekit::table.td>
                                        <x-wirekit::link href="{{ route('orders.show', $order) }}" wire:navigate>{{ $order->number }}</x-wirekit::link>
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td>{{ $order->product_name }}</x-wirekit::table.td>
                                    <x-wirekit::table.td hide-below="md">
                                        {{ $tab === 'sales' ? $order->buyer->username : $order->seller->username }}
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td>
                                        <x-wirekit::badge :intent="$order->status->color()" size="sm">{{ $order->status->label() }}</x-wirekit::badge>
                                    </x-wirekit::table.td>
                                    <x-wirekit::table.td align="right">
                                        <x-wirekit::price
                                            :amount="$tab === 'sales' ? $order->seller_amount_cents : $order->total_cents"
                                            :currency="$order->currency" :minor-units="true" />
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
