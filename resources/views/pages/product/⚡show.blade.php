<?php

use App\Models\Product;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Product $product;

    public function mount(Product $product): void
    {
        $this->product = $product->load(['category', 'subcategory', 'user']);
    }

    #[Computed]
    public function breadcrumbs(): array
    {
        $trail = [['label' => 'Domov', 'href' => route('home'), 'icon' => 'home'], ['label' => $this->product->category->category_name, 'href' => route('category.show', $this->product->category->slug)]];

        if ($this->product->subcategory) {
            $trail[] = [
                'label' => $this->product->subcategory->subcategory_name,
                'href' => route('subcategory.show', [$this->product->category->slug, $this->product->subcategory->slug]),
            ];
        }

        $trail[] = ['label' => $this->product->name];

        return $trail;
    }

    #[Computed]
    public function images(): array
    {
        return collect($this->product->images ?? [])
            ->map(
                fn($path, $i) => [
                    'src' => asset('storage/' . $path),
                    'alt' => $this->product->name . ' – fotka ' . ($i + 1),
                ],
            )
            ->values()
            ->all();
    }
};
?>

<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::breadcrumb :items="$this->breadcrumbs" />
        <x-wirekit::grid cols="1 lg:2" gap="xl">

            <x-wirekit::stack gap="md">
                @if (count($this->images))
                    <x-wirekit::lightbox name="product-media" :items="$this->images" :zoomable="true" :max-zoom="4"
                        :show-captions="false">
                        <x-wirekit::stack gap="sm">

                            <button type="button" x-on:click="openAt(0)"
                                aria-label="Zobraziť fotku {{ $product->name }} v plnej veľkosti"
                                class="wk-focus-ring-offset block w-full border-0 bg-transparent p-0"
                                style="cursor: zoom-in;">
                                <x-wirekit::image :src="$this->images[0]['src']" :alt="$this->images[0]['alt']" ratio="4/3" fit="contain"
                                    rounded />
                            </button>

                            @if (count($this->images) > 1)
                                <x-wirekit::grid cols="4 sm:5" gap="sm">
                                    @foreach ($this->images as $i => $image)
                                        @continue($i === 0)
                                        <button type="button" x-on:click="openAt({{ $i }})"
                                            aria-label="Zobraziť fotku {{ $i + 1 }}"
                                            class="wk-focus-ring-offset block w-full border-0 bg-transparent p-0"
                                            style="cursor: zoom-in;" wire:key="thumb-{{ $i }}">
                                            <x-wirekit::image :src="$image['src']" :alt="$image['alt']" ratio="1/1"
                                                fit="cover" rounded />
                                        </button>
                                    @endforeach
                                </x-wirekit::grid>
                            @endif

                        </x-wirekit::stack>
                    </x-wirekit::lightbox>
                @else
                    <x-wirekit::card surface="outline" class="rounded-3xl">
                        <x-wirekit::card.body class="p-8">
                            <x-wirekit::stack gap="sm" align="center">
                                <x-wirekit::icon name="photo" size="xl" />
                                <x-wirekit::text intent="muted">Inzerát nemá žiadne fotky.</x-wirekit::text>
                            </x-wirekit::stack>
                        </x-wirekit::card.body>
                    </x-wirekit::card>
                @endif
            </x-wirekit::stack>

            <x-wirekit::stack gap="lg">
                <x-wirekit::stack gap="sm" align="start">
                    <x-wirekit::row gap="xs" class="flex-wrap">
                        <x-wirekit::badge intent="primary" size="sm">
                            {{ $product->category->category_name }}
                        </x-wirekit::badge>

                        @if ($product->subcategory)
                            <x-wirekit::badge intent="neutral" size="sm">
                                {{ $product->subcategory->subcategory_name }}
                            </x-wirekit::badge>
                        @endif

                        <x-wirekit::badge :intent="$product->status->color()" size="sm">
                            {{ $product->status->label() }}
                        </x-wirekit::badge>
                    </x-wirekit::row>

                    <x-wirekit::heading level="1" size="3xl" weight="bold" class="tracking-tight">
                        {{ $product->name }}
                    </x-wirekit::heading>

                    <x-wirekit::heading level="2" size="2xl" weight="bold">
                        {{ number_format($product->price, 2, ',', ' ') }} €
                    </x-wirekit::heading>

                    <x-wirekit::row align="center" gap="xs">
                        <x-wirekit::icon name="clock" size="sm" />
                        <x-wirekit::text size="sm" intent="muted">Pridané</x-wirekit::text>
                        <x-wirekit::date-separator :date="$product->created_at" />
                    </x-wirekit::row>
                </x-wirekit::stack>

                <x-wirekit::card surface="outline" class="rounded-3xl">
                    <x-wirekit::card.body class="p-6">
                        <x-wirekit::stack gap="sm">
                            <x-wirekit::heading level="3" size="lg" weight="semibold">
                                Popis
                            </x-wirekit::heading>
                            <x-wirekit::text
                                class="leading-7 whitespace-pre-line">{{ $product->description }}</x-wirekit::text>
                        </x-wirekit::stack>
                    </x-wirekit::card.body>
                </x-wirekit::card>

                <x-wirekit::card surface="outline" class="rounded-3xl">
                    <x-wirekit::card.body class="p-6">
                        <x-wirekit::stack gap="md">
                            <x-wirekit::heading level="3" size="lg" weight="semibold">
                                Predajca
                            </x-wirekit::heading>

                            <x-wirekit::row align="center" gap="md">
                                <x-wirekit::avatar :src="$product->user?->profile_picture" :initials="$product->user?->initials ?? 'P'" :alt="$product->user?->username ?? 'Neznámy predajca'"
                                    from-initials size="xl" />

                                <x-wirekit::stack gap="2xs">
                                    <x-wirekit::text weight="semibold" size="lg">
                                        {{ $product->user?->username ?? 'Neznámy predajca' }}
                                    </x-wirekit::text>

                                    @if ($product->user?->location)
                                        <x-wirekit::row align="center" gap="xs">
                                            <x-wirekit::icon name="map-pin" size="sm" />
                                            <x-wirekit::text size="sm" intent="muted">
                                                {{ $product->user->location }}
                                            </x-wirekit::text>
                                        </x-wirekit::row>
                                    @endif
                                </x-wirekit::stack>
                            </x-wirekit::row>
                        </x-wirekit::stack>
                    </x-wirekit::card.body>
                </x-wirekit::card>
            </x-wirekit::stack>
        </x-wirekit::grid>
    </x-wirekit::stack>
</x-wirekit::container>
