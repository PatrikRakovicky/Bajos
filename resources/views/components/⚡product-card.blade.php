<?php

use App\Models\Product;
use Livewire\Component;

new class extends Component {
    public Product $product;
};
?>

<x-wirekit::product-card :name="$product->name" :href="route('product.show', $product->slug)" :image="$product->image" :image-alt="$product->name" :price="$product->price"
    currency="EUR" :description="$product->description" class="transition-shadow duration-200 hover:shadow-xl">
    <x-slot:action>
        <x-wirekit::stack gap="sm">
            <a href="{{ route('home') }}" wire:navigate>
                <x-wirekit::row align="center" justify="between" gap="sm">
                    <x-wirekit::badge intent="primary" size="sm">
                        {{ $product->category?->category_name ?? 'Bez kategórie' }}
                    </x-wirekit::badge>

                    <x-wirekit::date-separator :date="$product->created_at" />
                </x-wirekit::row>
            </a>

            <x-wirekit::card :href="$product->user ? route('user.show', $product->user) : null" surface="flat" chevron class="h-full">
                <x-wirekit::card.body>
                    <x-wirekit::stack gap="sm">
                        <x-wirekit::row align="center" gap="sm">
                            <x-wirekit::avatar :src="$product->user?->avatar_url" :initials="$product->user?->initials ?? 'P'" :alt="$product->user?->username ?? 'Neznámy predajca'" from-initials
                                size="lg" />

                            <x-wirekit::stack gap="xs">
                                <x-wirekit::text weight="semibold" truncate>
                                    {{ $product->user?->username ?? 'Neznámy predajca' }}
                                </x-wirekit::text>

                                <x-wirekit::row align="center" gap="xs">
                                    <x-wirekit::icon name="star" size="sm" color="var(--color-wk-warning)" />
                                    <x-wirekit::text size="sm" weight="medium">
                                        {{ number_format($product->user?->average_rating ?? 0, 1, ',', '') }}
                                    </x-wirekit::text>

                                    <x-wirekit::text size="xs" intent="muted">
                                        ({{ $product->user?->total_reviews ?? 0 }} hodnotení)
                                    </x-wirekit::text>
                                </x-wirekit::row>
                            </x-wirekit::stack>
                        </x-wirekit::row>

                        <x-wirekit::row align="center" gap="xs">
                            <x-wirekit::icon name="map-pin" size="sm" />

                            <x-wirekit::text size="xs" intent="muted">
                                {{ $product->user?->location }}
                            </x-wirekit::text>
                        </x-wirekit::row>
                    </x-wirekit::stack>
                </x-wirekit::card.body>
            </x-wirekit::card>
        </x-wirekit::stack>
    </x-slot:action>
</x-wirekit::product-card>
