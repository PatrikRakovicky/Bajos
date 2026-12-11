<?php

use App\Models\Product;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] #[Title('Všetky inzeráty')] class extends Component {
    private const PAGE = 24;

    public int $perPage = self::PAGE;

    #[Computed]
    public function total(): int
    {
        return Product::query()->whereNull('sold_at')->count();
    }

    #[Computed]
    public function products(): Collection
    {
        return Product::query()
            ->with(['category', 'user'])
            ->whereNull('sold_at')
            ->latest()
            ->latest('id')
            ->limit($this->perPage)
            ->get();
    }

    public function loadMore(): void
    {
        if ($this->perPage < $this->total) {
            $this->perPage += self::PAGE;
        }
    }
};
?>

@placeholder
<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-skeleton.page class="flex flex-col gap-6">
        <div class="flex flex-col gap-2">
            <x-skeleton.block class="h-9 w-64 max-w-full" />
            <x-skeleton.block class="h-4 w-80 max-w-full" />
        </div>
        <x-skeleton.product-grid :count="12" />
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-wirekit::stack gap="lg" align="stretch">
        <x-wirekit::stack gap="xs">
            <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">Všetky inzeráty</x-wirekit::heading>
            <x-wirekit::text intent="muted">{{ $this->total }} vecí čaká na nový príbeh.</x-wirekit::text>
        </x-wirekit::stack>

        @if ($this->products->isEmpty())
            <x-wirekit::empty-state icon="tag" title="Zatiaľ žiadne inzeráty" description="Buď prvý, kto niečo ponúkne.">
                <x-wirekit::button href="{{ route('create.product') }}" wire:navigate>Pridať inzerát</x-wirekit::button>
            </x-wirekit::empty-state>
        @else
            <x-wirekit::grid cols="2 sm:3 lg:4" gap="md">
                @foreach ($this->products as $product)
                    <livewire:product-card :product="$product" :key="'all-product-' . $product->id" />
                @endforeach
            </x-wirekit::grid>

            @if ($this->products->count() < $this->total)
                <div wire:intersect.margin.400px="loadMore" wire:key="load-more-{{ $perPage }}">
                    <div wire:loading.block wire:target="loadMore">
                        <x-skeleton.page>
                            <x-skeleton.product-grid :count="4" />
                        </x-skeleton.page>
                    </div>
                    <div class="flex justify-center py-6" wire:loading.remove wire:target="loadMore">
                        <x-wirekit::button intent="neutral" surface="ghost" wire:click="loadMore">
                            Zobraziť ďalšie
                        </x-wirekit::button>
                    </div>
                </div>
            @else
                <x-wirekit::text size="sm" intent="muted" class="py-6 text-center">To je všetko. Videl si všetky inzeráty.</x-wirekit::text>
            @endif
        @endif
    </x-wirekit::stack>

    <x-wirekit::scroll-to-top :above-fab="auth()->check()" />
</x-wirekit::container>
