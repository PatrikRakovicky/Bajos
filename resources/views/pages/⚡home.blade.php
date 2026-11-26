<?php

use App\Models\Category;
use App\Models\Product;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function categories()
    {
        return Category::orderBy('id')->get();
    }

    #[Computed]
    public function latestProducts()
    {
        return Product::with(['category', 'user'])
            ->latest()
            ->take(8)
            ->get();
    }
};
?>

<x-wirekit::stack>
    <x-wirekit::container max="xl" class="py-8 sm:py-10">
        <x-wirekit::stack gap="none">
            <x-wirekit::hero layout="lead" size="md" class="rounded-3xl p-6 sm:p-8">
                <x-slot:title>
                    Dobré veci si zaslúžia 
                    <span class="block" style="color: var(--color-wk-accent) !important;">nový príbeh.</span>
                </x-slot:title>

                <x-slot:lede>
                    <span class="mt-6 block">Objav výhodné kúsky z druhej ruky alebo predaj veci, ktoré už
                        nepotrebuješ.</span>
                </x-slot:lede>

                <x-slot:actions>
                    <x-wirekit::row class="flex-wrap" gap="sm">
                        <x-wirekit::button size="lg">
                            <x-slot:iconLeft>
                                <x-wirekit::icon name="shopping-bag" size="sm" />
                            </x-slot:iconLeft>
                            Objaviť ponuku
                        </x-wirekit::button>

                        <x-wirekit::button href="{{ route('create.product') }}" size="lg" intent="neutral" surface="outline">
                            <x-slot:iconLeft>
                                <x-wirekit::icon name="plus-circle" size="sm" />
                            </x-slot:iconLeft>
                            Pridať inzerát
                        </x-wirekit::button>
                    </x-wirekit::row>
                </x-slot:actions>
            </x-wirekit::hero>

            <x-wirekit::stack class="mt-12 sm:mt-16" gap="md">
                <x-wirekit::stack gap="xs">
                    <x-wirekit::heading level="2" size="2xl" weight="bold" class="tracking-tight sm:text-3xl">
                        Čo dnes hľadáš?
                    </x-wirekit::heading>
                    <x-wirekit::text size="sm" intent="muted" class="sm:text-base">
                        Od každodenných kúskov až po nečakané poklady.
                    </x-wirekit::text>
                </x-wirekit::stack>

                <x-wirekit::grid cols="2 sm:3 lg:6" gap="sm">
                    @foreach ($this->categories as $category)
                        <livewire:category-card :category="$category" :key="'category-' . $category->id" />
                    @endforeach
                </x-wirekit::grid>
            </x-wirekit::stack>

            <x-wirekit::stack class="mt-12 sm:mt-16" gap="md">
                <x-wirekit::row class="flex-col sm:flex-row sm:items-end sm:justify-between" gap="sm">
                    <x-wirekit::stack gap="xs">
                        <x-wirekit::heading level="2" size="2xl" weight="bold"
                            class="tracking-tight sm:text-3xl">
                            Najnovšie kúsky
                        </x-wirekit::heading>
                        <x-wirekit::text size="sm" intent="muted" class="sm:text-base">
                            Čerstvé prírastky, ktoré si zaslúžia druhú šancu.
                        </x-wirekit::text>
                    </x-wirekit::stack>

                    <x-wirekit::button intent="neutral" surface="ghost" size="sm">
                        Zobraziť všetky
                        <x-slot:iconRight>
                            <x-wirekit::icon name="arrow-right" size="sm" />
                        </x-slot:iconRight>
                    </x-wirekit::button>
                </x-wirekit::row>

                <x-wirekit::grid cols="2 sm:3 lg:4" gap="md">
                    @foreach ($this->latestProducts as $product)
                        <livewire:product-card :product="$product" :key="'product-' . $product->id" />
                    @endforeach
                </x-wirekit::grid>
            </x-wirekit::stack>

            <x-wirekit::grid cols="1 md:2" gap="md" class="mt-12 sm:mt-16">
                <x-wirekit::card surface="outline" class="flex flex-col justify-between gap-6 rounded-3xl p-6 sm:p-8">
                    <x-wirekit::stack gap="md">
                        <x-wirekit::card surface="flat" intent="muted" class="w-14 h-14 rounded-xl">
                            <x-wirekit::center class="h-full w-full text-foreground">
                                <x-wirekit::icon name="gift" size="xl" />
                            </x-wirekit::center>
                        </x-wirekit::card>
                        <x-wirekit::heading level="2" size="xl" weight="bold" class="sm:text-2xl">
                            Máš doma niečo navyše?
                        </x-wirekit::heading>
                        <x-wirekit::text size="sm" class="max-w-md leading-6 sm:text-base" intent="muted">
                            Poteš niekoho ďalšieho. Predaj veci, ktoré už nepoužívaš, a uvoľni si miesto na nové.
                        </x-wirekit::text>
                    </x-wirekit::stack>
                    <x-wirekit::button href="{{ route('create.product') }}">
                        Pridať inzerát
                        <x-slot:iconRight>
                            <x-wirekit::icon name="arrow-right" size="sm" />
                        </x-slot:iconRight>
                    </x-wirekit::button>
                </x-wirekit::card>

                <x-wirekit::card surface="outline" class="flex flex-col justify-between gap-6 rounded-3xl p-6 sm:p-8">
                    <x-wirekit::stack gap="md">
                        <x-wirekit::card surface="flat" intent="muted" class="w-14 h-14 rounded-xl">
                            <x-wirekit::center class="h-full w-full text-foreground">
                                <x-wirekit::icon name="sparkles" size="xl" />
                            </x-wirekit::center>
                        </x-wirekit::card>
                        <x-wirekit::heading level="2" size="xl" weight="bold" class="sm:text-2xl">
                            Nakupuj s dobrým pocitom
                        </x-wirekit::heading>
                        <x-wirekit::text size="sm" class="max-w-md leading-6 sm:text-base" intent="muted">
                            Daj použitým veciam nový život. Menej odpadu, viac radosti a kúsky, ktoré majú čo ponúknuť.
                        </x-wirekit::text>
                    </x-wirekit::stack>
                    <x-wirekit::row align="center" gap="xs">
                        <x-wirekit::icon name="arrow-path" size="sm" />
                        <x-wirekit::text size="sm" weight="medium" intent="muted">
                            Každý kúsok môže mať nový príbeh.
                        </x-wirekit::text>
                    </x-wirekit::row>
                </x-wirekit::card>
            </x-wirekit::grid>
        </x-wirekit::stack>
    </x-wirekit::container>
</x-wirekit::stack>
