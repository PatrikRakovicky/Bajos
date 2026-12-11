<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public function logout(): void
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        $this->redirect(route('home'));
    }

    #[Computed]
    public function notifications(): array
    {
        $user = auth()->user();

        if (! $user) {
            return [];
        }

        return $user
            ->notifications()
            ->latest()
            ->limit(30)
            ->get()
            ->map(function ($n) {
                $isDispute = in_array($n->data['kind'] ?? null, ['dispute_opened', 'payout_failed', 'chargeback_opened'], true);
                $orderId = $n->data['order_id'] ?? null;

                return [
                    'id' => $n->id,
                    'title' => $n->data['title'] ?? 'Upozornenie',
                    'body' => $n->data['body'] ?? null,
                    'type' => $n->data['type'] ?? 'Iné',
                    'timeLabel' => $n->created_at->diffForHumans(),
                    'read' => $n->read_at !== null,
                    'href' => $n->data['href'] ?? ($isDispute ? route('admin.disputes') : ($orderId ? route('orders.show', $orderId) : null)),
                ];
            })
            ->all();
    }

    public function markRead(string $id): void
    {
        auth()->user()?->unreadNotifications()->whereKey($id)->update(['read_at' => now()]);
    }

    public function markAllRead(): void
    {
        auth()->user()?->unreadNotifications()->update(['read_at' => now()]);
    }
};
?>

<x-wirekit::navbar class="px-4 sm:px-6 lg:px-8">
    <x-slot:brand>
        <x-wirekit::brand logo="/svg/bajos-logo.svg" darkLogo="/svg/bajos-logo-dark.svg" aria-label="Bajoš domov"
            href="/" size="md" />
    </x-slot:brand>

    <div class="min-w-0 flex-1 px-4 sm:px-6">
        <x-wirekit::input type="search" name="hladat" aria-label="Hľadať" placeholder="Názov produktu" class="w-full">
            <x-slot:trailing>
                <x-wirekit::button type="button" intent="neutral" surface="ghost" size="sm" aria-label="Hľadať"
                    class="h-8 w-8 p-0">
                    <x-slot:iconLeft>
                        <x-wirekit::icon name="search" size="sm" />
                    </x-slot:iconLeft>
                </x-wirekit::button>
            </x-slot:trailing>
        </x-wirekit::input>
    </div>

    <x-slot:actions>
        <x-wirekit::row gap="sm" class="shrink-0">
            <x-wirekit::theme-controller size="md" />

            @guest
                <x-wirekit::button :href="route('login')" intent="neutral" size="sm">
                    Prihlásiť sa
                </x-wirekit::button>

                <x-wirekit::button :href="route('register')" size="sm">
                    Registrovať sa
                </x-wirekit::button>
            @endguest

            @auth
                @php
                    $avatar = [
                        'initials' => auth()->user()->initials,
                        'fromInitials' => true,
                    ];

                    if (auth()->user()->avatar_url) {
                        $avatar['src'] = auth()->user()->avatar_url;
                    }
                @endphp

                <x-wirekit::notification-center :items="$this->notifications"
                    title="Upozornenia" empty-text="Zatiaľ žiadne upozornenia" wire:poll.30s
                    x-on:notification-read="$wire.markRead($event.detail.id)"
                    x-on:notification-read-all="$wire.markAllRead()" />

                <x-wirekit::dropdown placement="bottom-end">
                    <x-wirekit::dropdown.trigger>
                        <x-wirekit::profile :avatar="$avatar" :name="auth()->user()->username" as="button"
                            class="hover:bg-transparent!" />
                    </x-wirekit::dropdown.trigger>

                    <x-wirekit::dropdown.panel label="Účet">
                        <x-wirekit::dropdown.item href="{{ route('user.show', auth()->user()) }}">
                            Môj profil
                        </x-wirekit::dropdown.item>

                        <x-wirekit::dropdown.item href="{{ route('orders.index') }}">
                            Moje objednávky
                        </x-wirekit::dropdown.item>

                        <x-wirekit::dropdown.item href="{{ route('wallet') }}">
                            Peňaženka
                        </x-wirekit::dropdown.item>

                        <x-wirekit::dropdown.item href="{{ route('user.settings', auth()->user()) }}">
                            Nastavenia
                        </x-wirekit::dropdown.item>

                        @if (auth()->user()->isAdmin())
                            <x-wirekit::dropdown.separator />

                            <x-wirekit::dropdown.item href="{{ route('admin.dashboard') }}">
                                Admin
                            </x-wirekit::dropdown.item>
                        @endif

                        <x-wirekit::dropdown.separator />

                        <x-wirekit::dropdown.item wire:click="logout" danger>
                            Odhlásiť sa
                        </x-wirekit::dropdown.item>
                    </x-wirekit::dropdown.panel>
                </x-wirekit::dropdown>
            @endauth

        </x-wirekit::row>
    </x-slot:actions>
</x-wirekit::navbar>