<?php

use App\Enums\OfferStatus;
use App\Exceptions\EscrowException;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Product;
use App\Models\User;
use App\Services\EscrowService;
use App\Services\OfferService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    private const PAGE = 30;

    private const MAX_PHOTOS = 4;

    public bool $open = false;

    #[Locked]
    public ?int $conversationId = null;

    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public int $limit = self::PAGE;

    public string $body = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photos = [];

    public bool $offering = false;

    public string $offerAmount = '';

    public ?int $newChatUserId = null;

    public string $peopleSearch = '';

    #[On('chat-open')]
    public function openWith(int $userId, ?int $productId = null): void
    {
        if (! Auth::check()) {
            $this->redirectRoute('login', navigate: true);

            return;
        }

        $other = $userId !== Auth::id() ? User::find($userId) : null;

        if (! $other) {
            return;
        }

        $this->open = true;
        $this->openConversation(Conversation::between(Auth::user(), $other)->id);
        $this->productId = $productId && Product::whereKey($productId)->exists() ? $productId : null;
    }

    public function openConversation(int $id): void
    {
        if ($conversation = $this->conversations()->find($id)) {
            $this->conversationId = $conversation->id;
            $this->productId = null;
            $this->limit = self::PAGE;
            $this->reset('body', 'photos', 'offering', 'offerAmount');
            $this->resetValidation();
            $this->markRead($conversation);
        }
    }

    public function back(): void
    {
        $this->conversationId = null;
        $this->productId = null;
        $this->reset('body', 'photos', 'offering', 'offerAmount');
        $this->resetValidation();
    }

    public function updatedNewChatUserId(mixed $value): void
    {
        $this->newChatUserId = null;
        $this->peopleSearch = '';

        $other = (int) $value !== Auth::id() ? User::find((int) $value) : null;

        if ($other) {
            $this->openConversation(Conversation::between(Auth::user(), $other)->id);
        }
    }

    public function updatedPhotos(): void
    {
        try {
            $this->validatePhotos();
        } catch (ValidationException $e) {
            $this->photos = array_values(array_slice(array_filter($this->photos, fn ($photo) => $this->isImage($photo)), 0, self::MAX_PHOTOS));

            throw $e;
        }
    }

    public function removePhoto(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
    }

    public function send(): void
    {
        $this->body = trim($this->body);

        if (($this->body === '' && $this->photos === []) || ! $this->conversationId) {
            return;
        }

        $this->validate(['body' => ['max:2000']]);
        $this->validatePhotos();

        if (! ($conversation = $this->conversations()->find($this->conversationId))) {
            $this->conversationId = null;

            return;
        }

        $paths = collect($this->photos)->map(fn ($photo) => $photo->store("chat/{$conversation->id}", 'local'))->values()->all();

        $message = $conversation->messages()->create([
            'user_id' => Auth::id(),
            'body' => $this->body,
            'images' => $paths ?: null,
            'product_id' => $this->productId,
        ]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();

        $this->markRead($conversation);
        $this->reset('body', 'photos');
    }

    public function startOffer(): void
    {
        $this->offering = true;
        $this->offerAmount = '';
        $this->resetValidation('offerAmount');
    }

    public function makeOffer(OfferService $offers): void
    {
        $this->validate(['offerAmount' => ['required', 'regex:/^\d{1,6}([.,]\d{1,2})?$/']], [
            'offerAmount.required' => 'Zadaj sumu, ktorú ponúkaš.',
            'offerAmount.regex' => 'Zadaj sumu v eurách, napríklad 18 alebo 18,50.',
        ]);

        $conversation = $this->conversationId ? $this->conversations()->find($this->conversationId) : null;
        $product = $this->contextProduct($conversation);

        if (! $conversation || ! $product) {
            return;
        }

        try {
            $offers->make(Auth::user(), $conversation, $product, (int) round((float) str_replace(',', '.', $this->offerAmount) * 100));
        } catch (EscrowException $e) {
            $this->addError('offerAmount', $e->getMessage());

            return;
        }

        $this->productId = $product->id;
        $this->reset('offering', 'offerAmount');
        $this->markRead($conversation);
    }

    public function acceptOffer(int $messageId, OfferService $offers): void
    {
        $this->respondToOffer($messageId, fn (Message $offer) => $offers->accept(Auth::user(), $offer));
    }

    public function declineOffer(int $messageId, OfferService $offers): void
    {
        $this->respondToOffer($messageId, fn (Message $offer) => $offers->decline(Auth::user(), $offer));
    }

    public function buyOffer(int $messageId, EscrowService $escrow): void
    {
        $offer = $this->threadMessage($messageId);

        if (! $offer?->product) {
            return;
        }

        try {
            $order = $escrow->startCheckout(Auth::user(), $offer->product);
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', title: 'Nákup sa nepodaril', message: $e->getMessage());

            return;
        }

        $this->redirect($order->checkout_url);
    }

    public function loadOlder(): void
    {
        $conversation = $this->conversationId ? $this->conversations()->find($this->conversationId) : null;

        if ($conversation && $this->limit < $conversation->messages()->count()) {
            $this->limit = min($this->limit + self::PAGE, 500);
        }
    }

    public function render(): View
    {
        $thread = $this->open && $this->conversationId ? $this->buildThread() : null;
        $listing = $this->open && ! $thread;

        $unread = $this->unreadByConversation();

        return $this->view([
            'thread' => $thread,
            'conversations' => $listing ? $this->buildConversationList($unread) : [],
            'people' => $listing ? $this->searchPeople() : ['options' => [], 'truncated' => false],
            'unread' => (int) $unread->sum(),
        ]);
    }

    private function validatePhotos(): void
    {
        $this->validate([
            'photos' => ['array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ], [
            'photos.max' => 'Naraz môžeš poslať najviac '.self::MAX_PHOTOS.' fotky.',
            'photos.*.image' => 'Posielať môžeš len obrázky.',
            'photos.*.mimes' => 'Posielať môžeš len obrázky (JPG, PNG, WebP, GIF).',
            'photos.*.max' => 'Fotka môže mať najviac 5 MB.',
        ]);
    }

    private function isImage(mixed $photo): bool
    {
        return in_array(strtolower((string) $photo?->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)
            && str_starts_with((string) $photo->getMimeType(), 'image/');
    }

    private function respondToOffer(int $messageId, callable $answer): void
    {
        if (! ($offer = $this->threadMessage($messageId))) {
            return;
        }

        try {
            $answer($offer);
        } catch (EscrowException $e) {
            $this->dispatch('wirekit-toast', variant: 'danger', message: $e->getMessage());
        }
    }

    private function threadMessage(int $messageId): ?Message
    {
        return $this->conversationId && $this->conversations()->whereKey($this->conversationId)->exists()
            ? Message::query()->with('product')->where('conversation_id', $this->conversationId)->find($messageId)
            : null;
    }

    private function contextProduct(?Conversation $conversation): ?Product
    {
        if ($this->productId) {
            return Product::find($this->productId);
        }

        $productId = $conversation?->messages()->whereNotNull('product_id')->latest('id')->value('product_id');

        return $productId ? Product::find($productId) : null;
    }

    private function conversations(): Builder
    {
        return Conversation::forUser(Auth::id());
    }

    private function markRead(Conversation $conversation): void
    {
        $conversation->markReadFor(Auth::id());
    }

    private function unreadByConversation(): Collection
    {
        return Message::unreadCountsFor(Auth::id());
    }

    private function buildConversationList(Collection $unread): array
    {
        return $this->conversations()
            ->orderByDesc('last_message_at')
            ->limit(50)
            ->get()
            ->map(
                fn (Conversation $conversation) => [
                    'id' => $conversation->id,
                    'unread' => (int) $unread->get($conversation->id, 0),
                    ...$this->person($conversation->otherUser(Auth::id())),
                ],
            )
            ->all();
    }

    private function searchPeople(): array
    {
        $term = trim($this->peopleSearch);

        if (mb_strlen($term) < 2) {
            return ['options' => [], 'truncated' => false];
        }

        $hits = User::search($term)->whereKeyNot(Auth::id())->limit(21)->get();

        return [
            'options' => $hits
                ->take(20)
                ->map(
                    fn (User $user) => [
                        'value' => $user->id,
                        'label' => $user->username,
                        'avatar' => $user->avatar_url,
                    ],
                )
                ->all(),
            'truncated' => $hits->count() > 20,
        ];
    }

    private function buildThread(): ?array
    {
        if (! ($conversation = $this->conversations()->find($this->conversationId))) {
            $this->conversationId = null;

            return null;
        }

        $messages = $conversation->messages()->with('product')->latest('id')->limit($this->limit)->get()->reverse()->values();
        $myReadAt = $conversation->readAtFor(Auth::id());
        $newest = $messages->where('user_id', '!=', Auth::id())->last();

        if ($newest && (! $myReadAt || $newest->created_at->gt($myReadAt))) {
            $this->markRead($conversation);
        }

        $other = $conversation->otherUser(Auth::id());

        return [
            'id' => $conversation->id,
            'other' => [...$this->person($other), 'href' => $other ? route('user.show', $other) : null],
            'product' => $this->productSummary($conversation),
            'days' => $this->groupMessages($messages, $conversation->users->keyBy('id'), $other ? $conversation->readAtFor($other->id) : null),
        ];
    }

    private function productSummary(Conversation $conversation): ?array
    {
        $product = $this->contextProduct($conversation);

        if (! $product) {
            return null;
        }

        $isSeller = (int) $product->user_id === Auth::id();
        $available = ! $product->isSold() && ! $product->reservingOrder();
        $buyerHasOffered = $conversation->messages()->where('product_id', $product->id)->whereNotNull('offer_cents')->where('user_id', '!=', $product->user_id)->exists();

        return [
            'name' => $product->name,
            'href' => route('product.show', $product->slug),
            'image' => $product->image,
            'price' => $product->priceCents(),
            'sold' => $product->isSold(),
            'canOffer' => $available && (! $isSeller || $buyerHasOffered),
            'offerLabel' => $isSeller ? 'Protiponuka' : 'Ponúknuť cenu',
        ];
    }

    private function groupMessages(Collection $messages, Collection $users, ?Carbon $otherReadAt): array
    {
        return $messages
            ->groupBy(fn (Message $message) => $message->created_at->toDateString())
            ->map(
                fn (Collection $day, string $key) => [
                    'key' => $key,
                    'date' => $day->first()->created_at,
                    'runs' => $day->chunkWhile(fn (Message $message, $i, Collection $run) => $message->user_id === $run->last()->user_id)->map(function (Collection $run) use ($users, $otherReadAt) {
                        $mine = $run->first()->user_id === Auth::id();
                        $author = $this->person($users->get($run->first()->user_id));

                        return [
                            'id' => $run->first()->id,
                            'side' => $mine ? 'right' : 'left',
                            'author' => $mine ? [...$author, 'name' => 'Vy'] : $author,
                            'messages' => $run->map(function (Message $message) use ($mine, $otherReadAt) {
                                $read = $mine && $otherReadAt?->gte($message->created_at);

                                return [
                                    'id' => $message->id,
                                    'body' => $message->body,
                                    'images' => collect($message->images ?? [])->keys()->map(fn (int $i) => route('chat.image', [$message, $i]))->all(),
                                    'offer' => $message->isOffer() ? $this->offerSummary($message, $mine) : null,
                                    'at' => $message->created_at,
                                    'status' => $mine ? ($read ? 'read' : 'sent') : null,
                                    'statusTime' => $read ? $otherReadAt : null,
                                ];
                            }),
                        ];
                    }),
                ],
            )
            ->values()
            ->all();
    }

    private function offerSummary(Message $offer, bool $mine): array
    {
        $product = $offer->product;
        $iAmBuyer = $product && (int) $product->user_id !== Auth::id();
        $expiresAt = $offer->offerExpiresAt();
        $available = $product && ! $product->isSold();

        return [
            'amount' => $offer->offer_cents,
            'listed' => $product?->priceCents(),
            'product' => $product?->name ?? 'Odstránený inzerát',
            'status' => $offer->offer_status,
            'counter' => $product && (int) $offer->user_id === (int) $product->user_id,
            'canRespond' => ! $mine && $offer->offer_status === OfferStatus::Pending && $available,
            'canBuy' => $iAmBuyer && $offer->offer_status === OfferStatus::Accepted && $available && $expiresAt?->isFuture(),
            'expiresAt' => $offer->offer_status === OfferStatus::Accepted ? $expiresAt : null,
        ];
    }

    private function person(?User $user): array
    {
        return [
            'name' => $user?->username ?? 'Odstránený používateľ',
            'avatar' => $user?->avatar_url,
            'initials' => $user?->initials ?? '?',
        ];
    }
};
?>

@php
    $eur = fn (?int $cents): string => $cents === null ? '' : number_format($cents / 100, 2, ',', ' ') . ' €';
@endphp

<x-wirekit::stack gap="none" wire:poll.5s.visible>
    @unless ($open)
        <x-wirekit::fab.button wire:click="$set('open', true)" :label="$unread > 0 ? __('wirekit:::title, :count unread', ['title' => 'Chat', 'count' => $unread]) : 'Chat'">
            <x-wirekit::indicator>
                <x-wirekit::icon name="message" size="md" aria-hidden="true" />
                @if ($unread > 0)
                    <x-slot:badge>
                        <x-wirekit::badge intent="danger" size="sm" aria-hidden="true">
                            {{ $unread > 99 ? '99+' : $unread }}
                        </x-wirekit::badge>
                    </x-slot:badge>
                @endif
            </x-wirekit::indicator>
        </x-wirekit::fab.button>
    @endunless

    <x-wirekit::drawer name="chat" wire:model="open" position="end" size="sm" full-below="sm" :confirm-discard="false">
        <x-wirekit::drawer.header>
            @if ($thread)
                <x-wirekit::row gap="sm">
                    <x-wirekit::button size="sm" intent="neutral" surface="ghost" wire:click="back"
                        :aria-label="__('wirekit:::back to conversations')">
                        <x-wirekit::icon name="arrow-left" size="sm" aria-hidden="true" />
                    </x-wirekit::button>
                    @if ($thread['other']['href'])
                        <a href="{{ $thread['other']['href'] }}" wire:navigate class="flex items-center gap-2 hover:underline">
                            <x-wirekit::avatar size="sm" alt="" from-initials :src="$thread['other']['avatar']"
                                :initials="$thread['other']['initials']" />
                            <x-wirekit::text as="span" weight="semibold">{{ $thread['other']['name'] }}</x-wirekit::text>
                        </a>
                    @else
                        <x-wirekit::text as="span" weight="semibold">{{ $thread['other']['name'] }}</x-wirekit::text>
                    @endif
                </x-wirekit::row>
            @else
                Správy
            @endif
        </x-wirekit::drawer.header>

        <x-wirekit::drawer.body>
            <div wire:loading.block wire:target="openConversation,openWith,back">
                <x-skeleton.page class="flex flex-col gap-4">
                    <div class="flex items-center gap-3 rounded-xl border border-(--color-wk-border) p-2">
                        <x-skeleton.block class="size-12" rounded="lg" />
                        <div class="flex flex-1 flex-col gap-2">
                            <x-skeleton.block class="h-3 w-2/3" />
                            <x-skeleton.block class="h-3 w-1/3" />
                        </div>
                    </div>
                    @foreach (['w-2/3', 'w-1/2 self-end', 'w-3/5', 'w-2/5 self-end', 'w-1/2'] as $bubble)
                        <div class="flex items-end gap-2 {{ str_contains($bubble, 'self-end') ? 'flex-row-reverse' : '' }}">
                            <x-skeleton.block class="size-7" rounded="full" />
                            <x-skeleton.block class="h-10 {{ str_replace(' self-end', '', $bubble) }}" rounded="xl" />
                        </div>
                    @endforeach
                </x-skeleton.page>
            </div>

            <div wire:loading.remove wire:target="openConversation,openWith,back">
                @if ($thread)
                    <x-wirekit::stack gap="sm">
                        @if ($thread['product'])
                            @php($product = $thread['product'])
                            <div class="flex items-center gap-3 rounded-xl border border-(--color-wk-border) p-2">
                                <a href="{{ $product['href'] }}" wire:navigate class="flex min-w-0 flex-1 items-center gap-3">
                                    @if ($product['image'])
                                        <img src="{{ $product['image'] }}" alt="" class="size-12 shrink-0 rounded-lg object-cover" />
                                    @endif
                                    <div class="min-w-0">
                                        <x-wirekit::text size="sm" weight="semibold" truncate>{{ $product['name'] }}</x-wirekit::text>
                                        <x-wirekit::text size="sm" intent="muted">
                                            {{ $eur($product['price']) }}{{ $product['sold'] ? ' · predané' : '' }}
                                        </x-wirekit::text>
                                    </div>
                                </a>
                                @if ($product['canOffer'] && ! $offering)
                                    <x-wirekit::button size="sm" intent="primary" surface="soft" wire:click="startOffer">
                                        <x-slot:iconLeft><x-wirekit::icon name="tag" size="sm" /></x-slot:iconLeft>
                                        {{ $product['offerLabel'] }}
                                    </x-wirekit::button>
                                @endif
                            </div>
                        @endif

                        <x-wirekit::conversation wire:key="thread-{{ $thread['id'] }}" max-height="calc(100dvh - 18rem)"
                            @conversation-reached-top="$wire.loadOlder()">
                            <x-wirekit::stack gap="md">
                                @forelse ($thread['days'] as $day)
                                    <x-wirekit::date-separator wire:key="day-{{ $day['key'] }}" :date="$day['date']" />

                                    @foreach ($day['runs'] as $run)
                                        <x-wirekit::message-group wire:key="run-{{ $run['id'] }}" :author="$run['author']"
                                            :side="$run['side']">
                                            @foreach ($run['messages'] as $message)
                                                <x-wirekit::message wire:key="message-{{ $message['id'] }}" :author="$run['author']"
                                                    :side="$run['side']" :timestamp="$message['at']" :status="$message['status']"
                                                    :status-time="$message['statusTime']">
                                                    @if ($offer = $message['offer'])
                                                        <div class="flex flex-col gap-2" data-offer>
                                                            <span class="text-xs opacity-80">
                                                                {{ $offer['counter'] ? 'Protiponuka' : 'Ponuka' }} · {{ $offer['product'] }}
                                                            </span>
                                                            <span class="text-lg font-semibold">
                                                                {{ $eur($offer['amount']) }}
                                                                @if ($offer['listed'])
                                                                    <span class="text-sm font-normal line-through opacity-70">{{ $eur($offer['listed']) }}</span>
                                                                @endif
                                                            </span>
                                                            <span>
                                                                <x-wirekit::badge :intent="$offer['status']->color()" size="sm">{{ $offer['status']->label() }}</x-wirekit::badge>
                                                            </span>
                                                            @if ($offer['canRespond'])
                                                                <div class="flex flex-wrap gap-2">
                                                                    <x-wirekit::button size="sm" intent="success" wire:click="acceptOffer({{ $message['id'] }})" loading>Prijať</x-wirekit::button>
                                                                    <x-wirekit::button size="sm" intent="neutral" surface="outline" wire:click="declineOffer({{ $message['id'] }})" loading>Odmietnuť</x-wirekit::button>
                                                                </div>
                                                            @endif
                                                            @if ($offer['canBuy'])
                                                                <x-wirekit::button size="sm" intent="primary" wire:click="buyOffer({{ $message['id'] }})" loading>
                                                                    Kúpiť za {{ $eur($offer['amount']) }}
                                                                </x-wirekit::button>
                                                                <span class="text-xs opacity-80">Cena platí do {{ $offer['expiresAt']->format('j. n. H:i') }}.</span>
                                                            @endif
                                                        </div>
                                                    @else
                                                        {{ $message['body'] }}
                                                    @endif

                                                    @if ($message['images'])
                                                        <x-slot:attachments>
                                                            <div class="grid grid-cols-2 gap-1">
                                                                @foreach ($message['images'] as $i => $src)
                                                                    <a href="{{ $src }}" target="_blank" rel="noopener" wire:key="img-{{ $message['id'] }}-{{ $i }}">
                                                                        <img src="{{ $src }}" alt="Fotka {{ $i + 1 }}" loading="lazy"
                                                                            class="aspect-square w-full rounded-lg object-cover" />
                                                                    </a>
                                                                @endforeach
                                                            </div>
                                                        </x-slot:attachments>
                                                    @endif
                                                </x-wirekit::message>
                                            @endforeach
                                        </x-wirekit::message-group>
                                    @endforeach
                                @empty
                                    <x-wirekit::empty-state icon="message" title="Zatiaľ žiadne správy"
                                        description="Napíšte prvú správu nižšie." />
                                @endforelse
                            </x-wirekit::stack>
                        </x-wirekit::conversation>
                    </x-wirekit::stack>
                @elseif ($open)
                    <x-wirekit::stack gap="md">
                        <x-wirekit::combobox server name="newChatUserId" label="Nová konverzácia"
                            placeholder="Nájdite používateľa podľa mena" wire:model.live="newChatUserId" :value="$newChatUserId"
                            :options="$people['options']" :truncated="$people['truncated']"
                            x-on:search-change="$wire.set('peopleSearch', $event.detail.value)" />

                        <x-wirekit::stack gap="xs">
                            @forelse ($conversations as $conversation)
                                <x-wirekit::profile as="button" class="w-full"
                                    wire:key="conversation-{{ $conversation['id'] }}"
                                    wire:click="openConversation({{ $conversation['id'] }})" :avatar="[
                                        'src' => $conversation['avatar'],
                                        'initials' => $conversation['initials'],
                                        'alt' => '',
                                        'fromInitials' => true,
                                    ]"
                                    :name="$conversation['name']">
                                    @if ($conversation['unread'] > 0)
                                        <x-wirekit::spacer />
                                        <x-wirekit::badge intent="danger" size="sm">
                                            {{ $conversation['unread'] > 99 ? '99+' : $conversation['unread'] }}
                                        </x-wirekit::badge>
                                    @endif
                                </x-wirekit::profile>
                            @empty
                                <x-wirekit::empty-state icon="message" title="Zatiaľ žiadne konverzácie"
                                    description="Vyhľadajte niekoho vyššie a pošlite mu prvú správu." />
                            @endforelse
                        </x-wirekit::stack>
                    </x-wirekit::stack>
                @endif
            </div>
        </x-wirekit::drawer.body>

        @if ($thread)
            <x-wirekit::drawer.footer>
                @if ($offering)
                    <x-wirekit::form wire:submit="makeOffer" class="w-full">
                        <x-wirekit::stack gap="sm">
                            <x-wirekit::input name="offerAmount" wire:model="offerAmount" label="Tvoja ponuka" suffix="€"
                                inputmode="decimal" placeholder="{{ $thread['product'] ? number_format($thread['product']['price'] * 0.9 / 100, 2, ',', '') : '' }}"
                                :hint="$thread['product'] ? 'Cena inzerátu je ' . $eur($thread['product']['price']) . '.' : null"
                                :error="$errors->first('offerAmount')" autocomplete="off" />
                            <x-wirekit::row gap="sm">
                                <x-wirekit::button type="submit" intent="primary" loading-target="makeOffer">Poslať ponuku</x-wirekit::button>
                                <x-wirekit::button type="button" intent="neutral" surface="ghost" wire:click="$set('offering', false)">Zrušiť</x-wirekit::button>
                            </x-wirekit::row>
                        </x-wirekit::stack>
                    </x-wirekit::form>
                @else
                    <x-wirekit::form wire:submit="send" class="w-full">
                        <x-wirekit::stack gap="xs">
                            @if ($photos)
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($photos as $i => $photo)
                                        <div class="relative" wire:key="pending-photo-{{ $i }}">
                                            <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-14 rounded-lg object-cover" />
                                            <button type="button" wire:click="removePhoto({{ $i }})" aria-label="Odstrániť fotku {{ $i + 1 }}"
                                                class="absolute -top-1.5 -right-1.5 grid size-5 place-items-center rounded-full bg-black/70 text-white">
                                                <x-wirekit::icon name="close" size="xs" aria-hidden="true" />
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            @error('photos')
                                <x-wirekit::text size="xs" intent="danger">{{ $message }}</x-wirekit::text>
                            @enderror
                            @error('photos.*')
                                <x-wirekit::text size="xs" intent="danger">{{ $message }}</x-wirekit::text>
                            @enderror

                            <x-wirekit::button.group class="w-full">
                                <label class="inline-flex cursor-pointer items-center justify-center rounded-l-(--radius-wk-md) border border-(--color-wk-border) px-3 hover:bg-(--color-wk-bg-hover)"
                                    aria-label="Pridať fotky">
                                    <x-wirekit::icon name="plus" size="sm" aria-hidden="true" />
                                    <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif" multiple
                                        wire:model="photos" />
                                </label>
                                <x-wirekit::input name="body" wire:model="body" label="Správa" hide-label
                                    placeholder="Napíšte správu…" autocomplete="off" maxlength="2000" class="flex-1" />
                                <x-wirekit::button type="submit" loading loading-target="send,photos" aria-label="Odoslať">
                                    <x-wirekit::icon name="send" size="sm" aria-hidden="true" />
                                </x-wirekit::button>
                            </x-wirekit::button.group>
                        </x-wirekit::stack>
                    </x-wirekit::form>
                @endif
            </x-wirekit::drawer.footer>
        @endif
    </x-wirekit::drawer>
</x-wirekit::stack>
