<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Component;

new #[Lazy] class extends Component {
    public User $user;

    public int $rating = 0;

    public string $comment = '';

    public function mount(User $user): void
    {
        $this->user = $user;

        if ($mine = $this->myReview) {
            $this->rating = $mine->rating;
            $this->comment = $mine->comment;
        }
    }

    public function render(): \Illuminate\Contracts\View\View
    {
        return $this->view()->title($this->user->username);
    }

    #[Computed]
    public function products(): Collection
    {
        return $this->user->products()->with(['user', 'category'])->whereNull('sold_at')->latest()->get();
    }

    #[Computed]
    public function soldCount(): int
    {
        return $this->user->products()->whereNotNull('sold_at')->count();
    }

    #[Computed]
    public function reviews(): Collection
    {
        return $this->user->reviewsReceived()->with('reviewer')->latest()->limit(50)->get();
    }

    /** @return array<int, int> */
    #[Computed]
    public function breakdown(): array
    {
        $counts = $this->user->reviewsReceived()->selectRaw('rating, count(*) as aggregate')->groupBy('rating')->pluck('aggregate', 'rating');

        return collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $stars) => [$stars => (int) $counts->get($stars, 0)])->all();
    }

    #[Computed]
    public function myReview(): ?Review
    {
        return auth()->check() ? $this->user->reviewsReceived()->where('reviewer_id', auth()->id())->first() : null;
    }

    #[Computed]
    public function canReview(): bool
    {
        $me = auth()->id();

        if (! $me || $me === $this->user->id) {
            return false;
        }

        return Order::query()
            ->where('status', OrderStatus::Completed)
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('buyer_id', $me)->where('seller_id', $this->user->id))
                ->orWhere(fn ($q) => $q->where('seller_id', $me)->where('buyer_id', $this->user->id)))
            ->exists();
    }

    public function saveReview(): void
    {
        abort_unless($this->canReview, 403);

        try {
            $this->validate([
                'rating' => ['required', 'integer', 'between:1,5'],
                'comment' => ['required', 'string', 'min:3', 'max:1000'],
            ], [
                'rating.between' => 'Vyber počet hviezdičiek.',
                'comment.required' => 'Napíš pár slov o tom, ako to prebehlo.',
                'comment.min' => 'Napíš aspoň pár slov.',
            ]);
        } catch (ValidationException $e) {
            $this->dispatch('wirekit:focus-invalid');

            throw $e;
        }

        Review::updateOrCreate(
            ['reviewer_id' => auth()->id(), 'reviewed_user_id' => $this->user->id],
            ['rating' => $this->rating, 'comment' => trim($this->comment)],
        );

        unset($this->reviews, $this->breakdown, $this->myReview);
        $this->user->refresh();
        $this->dispatch('wirekit-toast', variant: 'success', message: 'Hodnotenie je uložené. Ďakujeme!');
    }
};
?>

@placeholder
<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-skeleton.page class="flex flex-col gap-8">
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="p-6">
                <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-6">
                        <x-skeleton.block class="size-16" rounded="full" />
                        <div class="flex flex-col gap-2">
                            <x-skeleton.block class="h-7 w-48" />
                            <x-skeleton.block class="h-4 w-40" />
                            <x-skeleton.block class="h-4 w-72 max-w-full" />
                        </div>
                    </div>
                    <x-skeleton.block class="h-10 w-40" />
                </div>
            </x-wirekit::card.body>
        </x-wirekit::card>

        <div class="flex flex-col gap-4">
            <x-skeleton.block class="h-7 w-36" />
            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @for ($i = 0; $i < 3; $i++)
                    <x-skeleton.product-card />
                @endfor
            </div>
        </div>

        <div class="flex flex-col gap-4">
            <x-skeleton.block class="h-7 w-32" />
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <x-wirekit::card surface="outline" class="rounded-3xl">
                    <x-wirekit::card.body class="flex flex-col items-center gap-3 p-6">
                        <x-skeleton.block class="h-10 w-16" />
                        <x-skeleton.block class="h-5 w-28" />
                        <x-wirekit::skeleton.text :lines="5" />
                    </x-wirekit::card.body>
                </x-wirekit::card>
                <div class="flex flex-col gap-4 lg:col-span-2">
                    @for ($i = 0; $i < 2; $i++)
                        <x-wirekit::card surface="outline" class="rounded-3xl">
                            <x-wirekit::card.body class="p-5">
                                <x-wirekit::skeleton.avatar />
                                <div class="mt-3"><x-wirekit::skeleton.text :lines="2" /></div>
                            </x-wirekit::card.body>
                        </x-wirekit::card>
                    @endfor
                </div>
            </div>
        </div>
    </x-skeleton.page>
</x-wirekit::container>
@endplaceholder

@php
    $isMe = auth()->id() === $user->id;
    $total = $user->total_reviews;
    $average = $user->average_rating;
@endphp

<x-wirekit::container max="xl" class="py-8 sm:py-10">
    <x-wirekit::stack gap="xl" align="stretch">
        <x-wirekit::card surface="outline" class="rounded-3xl">
            <x-wirekit::card.body class="p-6">
                <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <x-wirekit::row gap="lg" align="center">
                        <x-wirekit::avatar :src="$user->avatar_url" :initials="$user->initials" :alt="$user->username" from-initials size="xl" />
                        <x-wirekit::stack gap="xs">
                            <x-wirekit::heading level="1" size="2xl" weight="bold">{{ $user->username }}</x-wirekit::heading>
                            <x-wirekit::row gap="xs" align="center">
                                <x-wirekit::rating :value="$average" readonly size="sm" label="Hodnotenie" />
                                <x-wirekit::text size="sm" weight="semibold">{{ number_format($average, 1, ',', '') }}</x-wirekit::text>
                                <x-wirekit::text size="sm" intent="muted">({{ $total }} {{ $total === 1 ? 'hodnotenie' : ($total >= 2 && $total <= 4 ? 'hodnotenia' : 'hodnotení') }})</x-wirekit::text>
                            </x-wirekit::row>
                            <x-wirekit::row gap="md" class="flex-wrap">
                                @if ($user->location)
                                    <x-wirekit::row gap="xs" align="center">
                                        <x-wirekit::icon name="map-pin" size="sm" />
                                        <x-wirekit::text size="sm" intent="muted">{{ $user->location }}</x-wirekit::text>
                                    </x-wirekit::row>
                                @endif
                                <x-wirekit::row gap="xs" align="center">
                                    <x-wirekit::icon name="clock" size="sm" />
                                    <x-wirekit::text size="sm" intent="muted">Na Bajoši od {{ $user->created_at->translatedFormat('F Y') }}</x-wirekit::text>
                                </x-wirekit::row>
                                <x-wirekit::row gap="xs" align="center">
                                    <x-wirekit::icon name="tag" size="sm" />
                                    <x-wirekit::text size="sm" intent="muted">{{ $this->soldCount }} predaných</x-wirekit::text>
                                </x-wirekit::row>
                            </x-wirekit::row>
                        </x-wirekit::stack>
                    </x-wirekit::row>

                    @if ($isMe)
                        <x-wirekit::button intent="neutral" surface="outline" href="{{ route('user.settings', $user) }}" wire:navigate>
                            Upraviť profil
                        </x-wirekit::button>
                    @elseif (auth()->check())
                        <x-wirekit::button intent="primary" x-on:click="$dispatch('chat-open', { userId: {{ $user->id }} })">
                            <x-slot:iconLeft><x-wirekit::icon name="message" size="sm" /></x-slot:iconLeft>
                            Napísať správu
                        </x-wirekit::button>
                    @else
                        <x-wirekit::button intent="primary" href="{{ route('login') }}" wire:navigate>Prihlás sa a napíš</x-wirekit::button>
                    @endif
                </div>
            </x-wirekit::card.body>
        </x-wirekit::card>

        <x-wirekit::stack gap="md">
            <x-wirekit::heading level="2" size="xl" weight="semibold">Inzeráty ({{ $this->products->count() }})</x-wirekit::heading>
            @if ($this->products->isEmpty())
                <x-wirekit::empty-state icon="tag" title="Žiadne inzeráty"
                    :description="$isMe ? 'Pridaj svoj prvý inzerát.' : $user->username . ' práve nič nepredáva.'">
                    @if ($isMe)
                        <x-wirekit::button href="{{ route('create.product') }}" wire:navigate>Pridať inzerát</x-wirekit::button>
                    @endif
                </x-wirekit::empty-state>
            @else
                <x-wirekit::grid cols="1 sm:2 lg:3" gap="lg">
                    @foreach ($this->products as $product)
                        <livewire:product-card :product="$product" :key="'user-product-' . $product->id" />
                    @endforeach
                </x-wirekit::grid>
            @endif
        </x-wirekit::stack>

        <x-wirekit::stack gap="md">
            <x-wirekit::heading level="2" size="xl" weight="semibold">Hodnotenia</x-wirekit::heading>

            <x-wirekit::grid cols="1 lg:3" gap="lg">
                <x-wirekit::card surface="outline" class="rounded-3xl">
                    <x-wirekit::card.body class="p-6">
                        <x-wirekit::stack gap="md">
                            <x-wirekit::stack gap="xs" align="center">
                                <x-wirekit::heading level="3" size="3xl" weight="bold">{{ number_format($average, 1, ',', '') }}</x-wirekit::heading>
                                <x-wirekit::rating :value="$average" readonly label="Priemerné hodnotenie" />
                                <x-wirekit::text size="sm" intent="muted">{{ $total }} {{ $total === 1 ? 'hodnotenie' : ($total >= 2 && $total <= 4 ? 'hodnotenia' : 'hodnotení') }}</x-wirekit::text>
                            </x-wirekit::stack>
                            <x-wirekit::stack gap="xs">
                                @foreach ($this->breakdown as $stars => $count)
                                    <div class="flex items-center gap-2 text-sm" wire:key="stars-{{ $stars }}">
                                        <span class="w-3 text-right">{{ $stars }}</span>
                                        <x-wirekit::icon name="star" size="sm" color="var(--color-wk-warning)" />
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-(--color-wk-bg-muted)">
                                            <div class="h-full rounded-full bg-(--color-wk-warning)" style="width: {{ $total ? round($count / $total * 100) : 0 }}%"></div>
                                        </div>
                                        <span class="w-6 text-right text-(--color-wk-text-muted)">{{ $count }}</span>
                                    </div>
                                @endforeach
                            </x-wirekit::stack>
                        </x-wirekit::stack>
                    </x-wirekit::card.body>
                </x-wirekit::card>

                <x-wirekit::stack gap="md" class="lg:col-span-2">
                    @if ($this->canReview)
                        <x-wirekit::card surface="outline" class="rounded-3xl">
                            <x-wirekit::card.body class="p-6">
                                <form wire:submit="saveReview">
                                    <x-wirekit::stack gap="md">
                                        <x-wirekit::text weight="semibold">{{ $this->myReview ? 'Tvoje hodnotenie' : 'Ohodnoť ' . $user->username }}</x-wirekit::text>
                                        <x-wirekit::rating wire:model="rating" :value="$rating" label="Počet hviezdičiek" :error="$errors->first('rating')" />
                                        <x-wirekit::textarea wire:model="comment" label="Ako to prebehlo?" rows="3" maxlength="1000"
                                            placeholder="Rýchla komunikácia, tovar presne podľa popisu…" :error="$errors->first('comment')" />
                                        <div>
                                            <x-wirekit::button type="submit" intent="primary" loading-target="saveReview">
                                                {{ $this->myReview ? 'Upraviť hodnotenie' : 'Uložiť hodnotenie' }}
                                            </x-wirekit::button>
                                        </div>
                                    </x-wirekit::stack>
                                </form>
                            </x-wirekit::card.body>
                        </x-wirekit::card>
                    @endif

                    @forelse ($this->reviews as $review)
                        <x-wirekit::card surface="outline" class="rounded-3xl" wire:key="review-{{ $review->id }}">
                            <x-wirekit::card.body class="p-5">
                                <x-wirekit::stack gap="sm">
                                    <x-wirekit::row gap="sm" align="center" justify="between">
                                        <a href="{{ $review->reviewer ? route('user.show', $review->reviewer) : '#' }}" wire:navigate class="flex items-center gap-2 hover:underline">
                                            <x-wirekit::avatar size="sm" :src="$review->reviewer?->avatar_url" :initials="$review->reviewer?->initials ?? '?'" alt="" from-initials />
                                            <x-wirekit::text size="sm" weight="semibold">{{ $review->reviewer?->username ?? 'Odstránený používateľ' }}</x-wirekit::text>
                                        </a>
                                        <x-wirekit::text size="xs" intent="muted">{{ $review->created_at->diffForHumans() }}</x-wirekit::text>
                                    </x-wirekit::row>
                                    <x-wirekit::rating :value="$review->rating" readonly size="sm" label="Hodnotenie" />
                                    <x-wirekit::text class="whitespace-pre-line">{{ $review->comment }}</x-wirekit::text>
                                </x-wirekit::stack>
                            </x-wirekit::card.body>
                        </x-wirekit::card>
                    @empty
                        <x-wirekit::empty-state icon="star" title="Zatiaľ žiadne hodnotenia"
                            description="Hodnotenia pribudnú po dokončených nákupoch." />
                    @endforelse
                </x-wirekit::stack>
            </x-wirekit::grid>
        </x-wirekit::stack>
    </x-wirekit::stack>
</x-wirekit::container>
