<?php

use App\Exceptions\EscrowException;
use App\Models\Product;
use App\Services\EscrowService;
use App\Services\OfferService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component {
    public Product $product;

    #[Url(as: 'checkout', except: '')]
    public string $checkoutResult = '';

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

    #[Computed]
    public function purchaseState(): string
    {
        $user = auth()->user();

        if ($this->product->isSold()) {
            return 'sold';
        }

        if ($user && (int) $user->id === (int) $this->product->user_id) {
            return 'own';
        }

        if ($reserving = $this->product->reservingOrder()) {
            return $reserving->isBuyer($user) ? 'resume' : 'reserved';
        }

        return 'available';
    }

    #[Computed]
    public function acceptedOffer(): ?\App\Models\Message
    {
        return auth()->check() ? app(OfferService::class)->acceptedOfferFor(auth()->user(), $this->product) : null;
    }

    /** @return array{price: int, fee: int, total: int, seller_amount: int} */
    #[Computed]
    public function pricing(): array
    {
        return app(EscrowService::class)->pricingFor($this->acceptedOffer?->offer_cents ?? $this->product->priceCents());
    }

    public function checkout(EscrowService $escrow): void
    {
        $user = auth()->user();

        if (! $user) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        try {
            $order = $escrow->startCheckout($user, $this->product);
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', title: 'Nákup sa nepodaril', message: $e->getMessage());
            $this->product->refresh();
            unset($this->purchaseState);

            return;
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('wirekit-toast', variant: 'danger', title: 'Niečo sa pokazilo', message: 'Nič sa neúčtovalo. Skús to prosím znova.');

            return;
        }

        $this->redirect($order->checkout_url);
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
                                <x-wirekit::icon name="image" size="xl" />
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

                        @if ($product->isSold())
                            <x-wirekit::badge intent="danger" size="sm">Predané</x-wirekit::badge>
                        @endif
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
                        <x-wirekit::stack gap="md">
                            @switch($this->purchaseState)
                                @case('sold')
                                    <x-wirekit::alert intent="neutral" title="Predané">
                                        Tento inzerát už niekto kúpil.
                                    </x-wirekit::alert>
                                @break

                                @case('own')
                                    <x-wirekit::alert intent="info" title="Toto je tvoj inzerát">
                                        Keď ho niekto kúpi, dáme ti vedieť.
                                        @unless (auth()->user()->hasActiveBalance())
                                            Potom si len aktivuješ <x-wirekit::link href="{{ route('wallet') }}" wire:navigate>peňaženku</x-wirekit::link>,
                                            kam ti prídu peniaze.
                                        @endunless
                                    </x-wirekit::alert>
                                @break

                                @case('reserved')
                                    <x-wirekit::alert intent="warning" title="Rezervované">
                                        Tento inzerát práve niekto kupuje. Ak platbu nedokončí, o pár minút bude znova dostupný.
                                    </x-wirekit::alert>
                                @break

                                @default
                                    @if ($checkoutResult === 'cancelled')
                                        <x-wirekit::alert intent="neutral" title="Platba nebola dokončená">
                                            Nič sa neúčtovalo. Kúpu môžeš dokončiť, kým je inzerát pre teba rezervovaný.
                                        </x-wirekit::alert>
                                    @endif

                                    <x-wirekit::row align="center" gap="xs">
                                        <x-wirekit::icon name="shield-check" size="sm" />
                                        <x-wirekit::text weight="semibold">Kúp s ochranou kupujúceho</x-wirekit::text>
                                    </x-wirekit::row>

                                    <x-wirekit::text size="sm" intent="muted">
                                        Predajca dostane peniaze až keď potvrdíš, že ti tovar prišiel a je v poriadku.
                                        Ak neodošle včas alebo tovar nesedí s popisom, vrátime ti ich.
                                    </x-wirekit::text>

                                    @php($pricing = $this->pricing)
                                    @if ($this->acceptedOffer)
                                        <x-wirekit::alert intent="success" title="Predajca prijal tvoju ponuku">
                                            Kúpiš za {{ number_format($this->acceptedOffer->offer_cents / 100, 2, ',', ' ') }} € namiesto
                                            {{ number_format($product->priceCents() / 100, 2, ',', ' ') }} €. Cena platí do
                                            {{ $this->acceptedOffer->offerExpiresAt()->format('j. n. Y H:i') }}.
                                        </x-wirekit::alert>
                                    @endif
                                    <x-wirekit::data-list layout="summary">
                                        <x-wirekit::data-list.item label="Cena">
                                            <x-wirekit::price :amount="$pricing['price']" :currency="config('marketplace.currency')" :minor-units="true" />
                                        </x-wirekit::data-list.item>
                                        @if ($pricing['total'] > $pricing['price'])
                                            <x-wirekit::data-list.item label="Ochrana kupujúceho" emphasis="sub">
                                                <x-wirekit::price :amount="$pricing['total'] - $pricing['price']" :currency="config('marketplace.currency')" :minor-units="true" />
                                            </x-wirekit::data-list.item>
                                        @endif
                                        <x-wirekit::data-list.item label="Spolu" emphasis="total">
                                            <x-wirekit::price :amount="$pricing['total']" :currency="config('marketplace.currency')" :minor-units="true" />
                                        </x-wirekit::data-list.item>
                                    </x-wirekit::data-list>

                                    @auth
                                        <x-wirekit::button intent="primary" size="lg" class="w-full" wire:click="checkout" loading>
                                            {{ $this->purchaseState === 'resume' ? 'Dokončiť platbu' : 'Kúpiť za ' . number_format($pricing['total'] / 100, 2, ',', ' ') . ' €' }}
                                        </x-wirekit::button>
                                    @else
                                        <x-wirekit::button intent="primary" size="lg" class="w-full"
                                            href="{{ route('login') }}" wire:navigate>
                                            Prihlás sa a kúp
                                        </x-wirekit::button>
                                    @endauth

                                    @if ($this->purchaseState === 'available')
                                        <x-wirekit::button intent="neutral" surface="outline" size="lg" class="w-full"
                                            :href="auth()->guest() ? route('login') : null"
                                            x-on:click="if (! $el.getAttribute('href')) $dispatch('chat-open', { userId: {{ $product->user_id }}, productId: {{ $product->id }} })">
                                            <x-slot:iconLeft><x-wirekit::icon name="message" size="sm" /></x-slot:iconLeft>
                                            Napísať predajcovi alebo ponúknuť cenu
                                        </x-wirekit::button>
                                    @endif

                                    <x-wirekit::text size="xs" intent="muted" class="text-center">
                                        Platby bezpečne spracúva Stripe. Údaje o karte k nám nikdy neprídu.
                                    </x-wirekit::text>
                            @endswitch
                        </x-wirekit::stack>
                    </x-wirekit::card.body>
                </x-wirekit::card>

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

                            <a href="{{ $product->user ? route('user.show', $product->user) : '#' }}" wire:navigate class="flex items-center gap-4 rounded-xl hover:opacity-90">
                                <x-wirekit::avatar :src="$product->user?->avatar_url" :initials="$product->user?->initials ?? 'P'" :alt="$product->user?->username ?? 'Neznámy predajca'"
                                    from-initials size="xl" />

                                <x-wirekit::stack gap="xs">
                                    <x-wirekit::text weight="semibold" size="lg">
                                        {{ $product->user?->username ?? 'Neznámy predajca' }}
                                    </x-wirekit::text>

                                    @if ($product->user)
                                        <x-wirekit::row align="center" gap="xs">
                                            <x-wirekit::rating :value="$product->user->average_rating" readonly size="sm" label="Hodnotenie predajcu" />
                                            <x-wirekit::text size="sm" intent="muted">({{ $product->user->total_reviews }})</x-wirekit::text>
                                        </x-wirekit::row>
                                    @endif

                                    @if ($product->user?->location)
                                        <x-wirekit::row align="center" gap="xs">
                                            <x-wirekit::icon name="map-pin" size="sm" />
                                            <x-wirekit::text size="sm" intent="muted">
                                                {{ $product->user->location }}
                                            </x-wirekit::text>
                                        </x-wirekit::row>
                                    @endif
                                </x-wirekit::stack>
                            </a>

                            @if ($product->user && auth()->id() !== $product->user_id)
                                <x-wirekit::button intent="neutral" surface="outline"
                                    :href="auth()->guest() ? route('login') : null"
                                    x-on:click="if (! $el.getAttribute('href')) $dispatch('chat-open', { userId: {{ $product->user_id }}, productId: {{ $product->id }} })">
                                    <x-slot:iconLeft><x-wirekit::icon name="message" size="sm" /></x-slot:iconLeft>
                                    Napísať predajcovi
                                </x-wirekit::button>
                            @endif
                        </x-wirekit::stack>
                    </x-wirekit::card.body>
                </x-wirekit::card>
            </x-wirekit::stack>
        </x-wirekit::grid>
    </x-wirekit::stack>

</x-wirekit::container>