<?php

use App\Rules\RealPhoneNumber;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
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

        $path = Auth::user()->profile_picture;

        return $path ? Storage::disk('public')->url($path) : null;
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

<x-wirekit::center class="px-4 py-12">
    <x-wirekit::card surface="outline" class="w-full max-w-md">
        <x-wirekit::card.body class="p-6">
            <x-wirekit::stack gap="lg" align="stretch">

                <x-wirekit::stack gap="sm" align="center">
                    <label for="profile-photo" role="button" tabindex="0" aria-label="Zmeniť profilovú fotku"
                        x-on:keydown.enter.prevent="$el.click()" x-on:keydown.space.prevent="$el.click()"
                        class="group relative block size-16 shrink-0 cursor-pointer overflow-hidden rounded-full
                               focus-visible:outline-2 focus-visible:outline-offset-2
                               focus-visible:outline-[var(--color-wk-ring)]">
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

                    <x-wirekit::input label="Lokalita" name="location" wire:model.live.blur="location"
                        placeholder="Dunajská Streda" autocomplete="address-level2" />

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
</x-wirekit::center>
