<?php

use App\Rules\RealPhoneNumber;
use App\Enums\SellerAccountState;
use App\Services\LocationLookup;
use App\Services\Payments\PaymentGatewayException;
use App\Services\SellerAccountService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Attributes\Lazy;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Lazy] class extends Component {
    use WithFileUploads;

    #[Validate('nullable|image|max:2048')]
    public $photo = null;

    #[Validate('required|string|max:30')]
    public string $username = '';

    #[Validate(['nullable', 'string', 'max:16', new RealPhoneNumber()])]
    public string $phone = '';

    #[Validate('nullable|string|max:100')]
    public string $location = '';

    public function mount(): void
    {
        $user = Auth::user();

        if ($user->stripe_account_id && $user->stripe_account_state !== SellerAccountState::Active) {
            try {
                app(SellerAccountService::class)->refresh($user);
            } catch (PaymentGatewayException $e) {
                report($e);
            }
        }

        $this->username = $user->username;
        $this->phone = $user->phone ?? '';
        $this->location = $user->location ?? '';
    }

    #[Computed]
    public function previewUrl(): ?string
    {
        if ($this->photo) {
            return $this->photo->temporaryUrl();
        }

        return Auth::user()->avatar_url;
    }

    public function useCoordinates(float $latitude, float $longitude, LocationLookup $locations): void
    {
        $town = $locations->fromCoordinates($latitude, $longitude);

        if ($town === null) {
            $this->dispatch('wirekit-toast', variant: 'warning', message: 'Mesto sa nepodarilo zistiť. Napíš ho, prosím, ručne.');

            return;
        }

        $this->location = $town;
        $this->dispatch('wirekit-toast', variant: 'info', message: "Lokalita: {$town}. Ulož zmeny, aby sa zapísala.");
    }

    public function stage(string $value): void
    {
        $this->validateOnly('username', dataOverrides: ['username' => $value]);

        $this->username = $value;
        $this->dispatch('wirekit:inline-edit-saved', name: 'username');
    }

    public function updatedPhoto(): void
    {
        try {
            $this->validateOnly('photo');
        } catch (ValidationException $e) {
            $this->reset('photo');
            throw $e;
        }
    }

    public function save(): void
    {
        try {
            $validated = $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('wirekit:focus-invalid');
            throw $e;
        }

        $user = Auth::user();

        $data = [
            'username' => $validated['username'],
            'phone' => $validated['phone'] ?: null,
            'location' => $validated['location'] ?: null,
        ];

        if ($this->photo) {
            if ($user->profile_picture) {
                Storage::disk('public')->delete($user->profile_picture);
            }

            $data['profile_picture'] = $this->photo->store('profile-pictures', 'public');
        }

        $user->forceFill($data)->save();
    }

    public function logout(): void
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        $this->redirect(route('home'));
    }
};
?>

@placeholder
<x-wirekit::center class="flex-col gap-6 px-4 py-12">
    <x-skeleton.page class="flex w-full max-w-md flex-col gap-6">
        <x-wirekit::card surface="outline" class="w-full">
            <x-wirekit::card.body class="flex flex-col gap-6 p-6">
                <div class="flex flex-col items-center gap-3">
                    <x-skeleton.block class="size-16" rounded="full" />
                    <x-skeleton.block class="h-6 w-40" />
                </div>
                <x-skeleton.block class="h-px w-full" />
                @for ($i = 0; $i < 4; $i++)
                    <div class="flex flex-col gap-2">
                        <x-skeleton.block class="h-4 w-28" />
                        <x-skeleton.block class="h-10 w-full" />
                    </div>
                @endfor
                <x-skeleton.block class="h-10 w-full" />
                <x-skeleton.block class="h-10 w-full" />
            </x-wirekit::card.body>
        </x-wirekit::card>
        <x-wirekit::card surface="outline" class="w-full">
            <x-wirekit::card.body class="flex flex-col gap-4 p-6">
                <div class="flex items-center justify-between">
                    <x-skeleton.block class="h-6 w-40" />
                    <x-skeleton.block class="h-6 w-24" rounded="full" />
                </div>
                <x-wirekit::skeleton.text :lines="3" />
                <x-skeleton.block class="h-10 w-full" />
            </x-wirekit::card.body>
        </x-wirekit::card>
    </x-skeleton.page>
</x-wirekit::center>
@endplaceholder

<x-wirekit::center class="flex-col gap-6 px-4 py-12">
    <x-wirekit::card surface="outline" class="w-full max-w-md">
        <x-wirekit::card.body class="p-6">
            <x-wirekit::stack gap="lg" align="stretch">

                <x-wirekit::stack gap="sm" align="center">
                    <label for="profile-photo" role="button" tabindex="0" aria-label="Zmeniť profilovú fotku"
                        x-on:keydown.enter.prevent="$el.click()" x-on:keydown.space.prevent="$el.click()"
                        class="group relative block size-16 shrink-0 cursor-pointer overflow-hidden rounded-full
                               focus-visible:outline-2 focus-visible:outline-offset-2
                               focus-visible:outline-(--color-wk-ring)">
                        <x-wirekit::avatar :src="$this->previewUrl()" :initials="auth()->user()->initials" :alt="auth()->user()->username" from-initials
                            size="xl" />

                        <span
                            class="pointer-events-none absolute inset-0 flex items-center justify-center
                                   rounded-full bg-black/40 text-white opacity-0
                                   transition-opacity duration-200
                                   group-hover:opacity-100
                                   group-focus-visible:opacity-100">
                            <x-wirekit::icon name="edit" />
                        </span>
                    </label>

                    <div class="hidden">
                        <x-wirekit::file-upload id="profile-photo" wire:model="photo" name="photo"
                            accept="image/png,image/jpeg,image/webp" />
                    </div>

                    @error('photo')
                        <x-wirekit::text size="sm" intent="danger" align="center">{{ $message }}</x-wirekit::text>
                    @enderror

                    <x-wirekit::inline-edit name="username" aria-label="Používateľské meno" context="Používateľské meno"
                        :value="$username" size="md" trigger="hover" width="auto" commit-on="blur"
                        autocomplete="name" maxlength="30"
                        wire:wirekit:inline-edit-confirmed="stage($event.detail.value)" class="pl-14" />
                </x-wirekit::stack>

                <x-wirekit::divider />

                <x-wirekit::stack gap="md" align="stretch">
                    <x-wirekit::row gap="sm" class="items-end">
                        <div class="flex-1">
                            <x-wirekit::input label="E-mailová adresa" name="email" type="email" :value="auth()->user()->email"
                                disabled autocomplete="email" />
                        </div>
                        <x-wirekit::button type="button" intent="neutral" surface="outline">
                            Zmeniť e-mail
                        </x-wirekit::button>
                    </x-wirekit::row>

                    <x-wirekit::phone label="Telefónne číslo" name="phone" :value="auth()->user()->phone"
                        wire:model.live.blur="phone" country="SK" :country-order="['SK', 'CZ', 'HU', 'PL', 'AT']" placeholder="900 123 456"
                        x-on:input="$el.value = $el.value.replace(/[^\d+]/g, '')" counter maxlength="16" />

                    <x-wirekit::row gap="sm" class="items-end" x-data="{
                        locating: false,
                        locate() {
                            if (! navigator.geolocation) {
                                $dispatch('wirekit-toast', { variant: 'warning', message: 'Tvoj prehliadač nevie zistiť polohu.' });
                                return;
                            }
                            this.locating = true;
                            navigator.geolocation.getCurrentPosition(
                                (position) => $wire.useCoordinates(position.coords.latitude, position.coords.longitude).finally(() => this.locating = false),
                                () => { this.locating = false; $dispatch('wirekit-toast', { variant: 'warning', message: 'Polohu sa nepodarilo zistiť. Povoľ ju v prehliadači alebo napíš mesto.' }); },
                                { timeout: 10000, maximumAge: 600000 },
                            );
                        },
                    }">
                        <div class="flex-1">
                            <x-wirekit::input label="Lokalita" name="location" wire:model.live.blur="location"
                                placeholder="Dunajská Streda" autocomplete="address-level2" />
                        </div>
                        <x-wirekit::button type="button" intent="neutral" surface="outline" x-on:click="locate()"
                            x-bind:disabled="locating" aria-label="Zistiť moju polohu">
                            <x-slot:iconLeft><x-wirekit::icon name="map-pin" size="sm" /></x-slot:iconLeft>
                            <span x-text="locating ? 'Zisťujem…' : 'Zistiť'">Zistiť</span>
                        </x-wirekit::button>
                    </x-wirekit::row>

                    <x-wirekit::row gap="sm" class="items-end">
                        <div class="flex-1">
                            <x-wirekit::password-input label="Heslo" name="password_display" value="roblox" disabled
                                :toggle="false" autocomplete="off" />
                        </div>
                        <x-wirekit::button type="button" intent="neutral" surface="outline">
                            Zmeniť heslo
                        </x-wirekit::button>
                    </x-wirekit::row>
                </x-wirekit::stack>

                <x-wirekit::button intent="primary" wire:click="save" wire:loading.attr="disabled"
                    wire:target="save,photo">
                    <span wire:loading.remove wire:target="save">Uložiť zmeny</span>
                    <span wire:loading wire:target="save">Ukladám...</span>
                </x-wirekit::button>

                <x-wirekit::button intent="danger" surface="outline" wire:click="logout">
                    Odhlásiť sa
                </x-wirekit::button>
            </x-wirekit::stack>
        </x-wirekit::card.body>
    </x-wirekit::card>

    @php
        $me = auth()->user();
        $state = $me->stripe_account_state;
        $address = collect([$me->address_line1, trim($me->address_postal_code . ' ' . $me->address_city)])->filter()->implode(', ');
    @endphp

    <x-wirekit::card surface="outline" class="w-full max-w-md">
        <x-wirekit::card.body class="p-6">
            <x-wirekit::stack gap="md" align="stretch">
                <x-wirekit::row gap="sm" align="center" justify="between">
                    <x-wirekit::heading level="2" size="lg" weight="semibold">Overenie a platby</x-wirekit::heading>
                    @if ($me->stripe_account_id && $state)
                        <x-wirekit::badge :intent="$state->color()" dot>{{ $state->label() }}</x-wirekit::badge>
                    @else
                        <x-wirekit::badge intent="neutral" dot>Neaktivované</x-wirekit::badge>
                    @endif
                </x-wirekit::row>

                @if (! $me->stripe_account_id)
                    <x-wirekit::text size="sm" intent="muted">
                        Predávať môžeš aj bez overenia. Keď sa ti niečo predá, požiadame ťa o meno, dátum narodenia
                        a adresu, aby ti mohli prísť peniaze do peňaženky.
                    </x-wirekit::text>
                @else
                    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-(--color-wk-text-muted)">Meno</dt>
                        <dd>{{ $me->legal_name ?: '—' }}</dd>
                        <dt class="text-(--color-wk-text-muted)">Dátum narodenia</dt>
                        <dd>{{ $me->birth_date ? \Illuminate\Support\Carbon::parse($me->birth_date)->format('j. n. Y') : '—' }}</dd>
                        <dt class="text-(--color-wk-text-muted)">Adresa</dt>
                        <dd>{{ $address ?: '—' }}</dd>
                        <dt class="text-(--color-wk-text-muted)">Bankový účet</dt>
                        <dd>{{ $me->bank_last4 ? 'IBAN •••• ' . $me->bank_last4 : 'Zatiaľ nepridaný' }}</dd>
                    </dl>

                    @if (in_array($state, [\App\Enums\SellerAccountState::Failed, \App\Enums\SellerAccountState::DocumentRequired, \App\Enums\SellerAccountState::Incomplete], true))
                        <x-wirekit::alert intent="warning">
                            Overenie potrebuje tvoju pozornosť, inak ti nemôžu prísť peniaze z predajov.
                        </x-wirekit::alert>
                    @endif
                @endif

                <x-wirekit::button href="{{ route('wallet') }}" wire:navigate intent="neutral" surface="outline">
                    <x-slot:iconLeft><x-wirekit::icon name="coins" size="sm" /></x-slot:iconLeft>
                    {{ $me->stripe_account_id ? 'Otvoriť peňaženku' : 'Aktivovať peňaženku' }}
                </x-wirekit::button>
            </x-wirekit::stack>
        </x-wirekit::card.body>
    </x-wirekit::card>
</x-wirekit::center>
