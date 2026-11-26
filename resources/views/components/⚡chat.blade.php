<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

new class extends Component {
    private const PAGE = 30;

    public bool $open = false;

    #[Locked]
    public ?int $conversationId = null;

    #[Locked]
    public int $limit = self::PAGE;

    #[Validate('max:2000')]
    public string $body = '';

    public ?int $newChatUserId = null;
    public string $peopleSearch = '';

    public function openConversation(int $id): void
    {
        if ($conversation = $this->conversations()->find($id)) {
            $this->conversationId = $conversation->id;
            $this->limit = self::PAGE;
            $this->body = '';
            $this->resetValidation();
            $this->markRead($conversation);
        }
    }

    public function back(): void
    {
        $this->conversationId = null;
        $this->body = '';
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

    public function send(): void
    {
        $this->body = trim($this->body);

        if ($this->body === '' || !$this->conversationId) {
            return;
        }

        $this->validate();

        if (!($conversation = $this->conversations()->find($this->conversationId))) {
            $this->conversationId = null;

            return;
        }

        $message = $conversation->messages()->create(['user_id' => Auth::id(), 'body' => $this->body]);
        $conversation->forceFill(['last_message_at' => $message->created_at])->save();

        $this->markRead($conversation);
        $this->body = '';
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
        $listing = $this->open && !$thread;

        $unread = $this->unreadByConversation();

        return $this->view([
            'thread' => $thread,
            'conversations' => $listing ? $this->buildConversationList($unread) : [],
            'people' => $listing ? $this->searchPeople() : ['options' => [], 'truncated' => false],
            'unread' => (int) $unread->sum(),
        ]);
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
                fn(Conversation $conversation) => [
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
                    fn(User $user) => [
                        'value' => $user->id,
                        'label' => $user->username,
                        'avatar' => $user->profile_picture,
                    ],
                )
                ->all(),
            'truncated' => $hits->count() > 20,
        ];
    }

    private function buildThread(): ?array
    {
        if (!($conversation = $this->conversations()->find($this->conversationId))) {
            $this->conversationId = null;

            return null;
        }

        $messages = $conversation->messages()->latest('id')->limit($this->limit)->get()->reverse()->values();
        $myReadAt = $conversation->readAtFor(Auth::id());
        $newest = $messages->where('user_id', '!=', Auth::id())->last();

        if ($newest && (!$myReadAt || $newest->created_at->gt($myReadAt))) {
            $this->markRead($conversation);
        }

        return [
            'id' => $conversation->id,
            'other' => $this->person($other = $conversation->otherUser(Auth::id())),
            'days' => $this->groupMessages($messages, $conversation->users->keyBy('id'), $other ? $conversation->readAtFor($other->id) : null),
        ];
    }

    private function groupMessages(Collection $messages, Collection $users, ?Carbon $otherReadAt): array
    {
        return $messages
            ->groupBy(fn(Message $message) => $message->created_at->toDateString())
            ->map(
                fn(Collection $day, string $key) => [
                    'key' => $key,
                    'date' => $day->first()->created_at,
                    'runs' => $day->chunkWhile(fn(Message $message, $i, Collection $run) => $message->user_id === $run->last()->user_id)->map(function (Collection $run) use ($users, $otherReadAt) {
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

    private function person(?User $user): array
    {
        return [
            'name' => $user?->username ?? 'Odstránený používateľ',
            'avatar' => $user?->profile_picture,
            'initials' => $user?->initials ?? '?',
        ];
    }
};
?>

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
                    <x-wirekit::avatar size="sm" alt="" from-initials :src="$thread['other']['avatar']"
                        :initials="$thread['other']['initials']" />
                    <x-wirekit::text as="span" weight="semibold">{{ $thread['other']['name'] }}</x-wirekit::text>
                </x-wirekit::row>
            @else
                Správy
            @endif
        </x-wirekit::drawer.header>

        <x-wirekit::drawer.body>
            @if ($thread)
                <x-wirekit::conversation wire:key="thread-{{ $thread['id'] }}" max-height="calc(100dvh - 14rem)"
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
                                            :status-time="$message['statusTime']">{{ $message['body'] }}</x-wirekit::message>
                                    @endforeach
                                </x-wirekit::message-group>
                            @endforeach
                        @empty
                            <x-wirekit::empty-state icon="message" title="Zatiaľ žiadne správy"
                                description="Napíšte prvú správu nižšie." />
                        @endforelse
                    </x-wirekit::stack>
                </x-wirekit::conversation>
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
        </x-wirekit::drawer.body>

        @if ($thread)
            <x-wirekit::drawer.footer>
                <x-wirekit::form wire:submit="send" class="w-full">
                    <x-wirekit::button.group class="w-full">
                        <x-wirekit::input name="body" wire:model="body" label="Správa" hide-label
                            placeholder="Napíšte správu…" autocomplete="off" maxlength="2000" class="flex-1" />
                        <x-wirekit::button type="submit" loading loading-target="send" aria-label="Odoslať">
                            <x-wirekit::icon name="send" size="sm" aria-hidden="true" />
                        </x-wirekit::button>
                    </x-wirekit::button.group>
                </x-wirekit::form>
            </x-wirekit::drawer.footer>
        @endif
    </x-wirekit::drawer>
</x-wirekit::stack>
