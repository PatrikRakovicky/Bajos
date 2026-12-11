<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;
use App\Enums\ProductStatus;
use Illuminate\Validation\Rules\Enum;

new class extends Component {
    use WithFileUploads;

    public array $newPhotos = [];

    #[
        Validate([
            'photos' => 'required|array|min:1|max:10',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]),
    ]
    public array $photos = [];

    #[Validate('required|string|max:255')]
    public string $product_name = '';

    #[Validate('required|string|max:5000')]
    public string $product_description = '';

    #[Validate('required|numeric|min:0|max:10000')]
    public string $price = '';

    #[Validate(['required', new Enum(ProductStatus::class)])]
    public string $status = '';

    #[Validate('required|integer|exists:categories,id')]
    public string $category_id = '';

    #[Validate('required|integer|exists:subcategories,id')]
    public string $subcategory_id = '';

    #[Computed]
    public function categories(): array
    {
        return Category::pluck('category_name', 'id')->all();
    }

    #[Computed]
    public function subcategories(): array
    {
        return $this->category_id ? Subcategory::where('category_id', $this->category_id)->pluck('subcategory_name', 'id')->all() : [];
    }

    #[Computed]
    public function previews(): array
    {
        return collect($this->photos)->map(fn($p) => ['id' => $p->getFilename(), 'src' => $p->temporaryUrl(), 'alt' => $p->getClientOriginalName()])->all();
    }

    #[Computed]
    public function photosOk(): bool
    {
        return count($this->photos) > 0 && !$this->getErrorBag()->hasAny(['photos', 'newPhotos.*']);
    }

    #[Computed]
    public function detailsOk(): bool
    {
        $fields = ['product_name', 'product_description', 'price', 'status', 'category_id', 'subcategory_id'];

        return collect($fields)->every(fn($f) => trim($this->$f) !== '') && !$this->getErrorBag()->hasAny($fields);
    }

    public function updatedNewPhotos(): void
    {
        try {
            $this->validate(['newPhotos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120']);
        } catch (ValidationException $e) {
            $this->reset('newPhotos');
            $this->dispatch('wirekit:file-upload-reset', id: 'photo-upload');
            throw $e;
        }

        $this->photos = array_slice([...$this->photos, ...$this->newPhotos], 0, 10);
        $this->reset('newPhotos');
        $this->resetValidation('photos');
        $this->dispatch('wirekit:file-upload-reset', id: 'photo-upload');
    }

    public function removePhoto(int $index): void
    {
        if (!isset($this->photos[$index])) {
            return;
        }

        $this->photos[$index]->delete();
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetValidation('photos');
    }

    public function updatedCategoryId(): void
    {
        $this->reset('subcategory_id');
        $this->resetValidation('subcategory_id');
    }

    #[Computed]
    public function statuses(): array
    {
        return collect(ProductStatus::cases())
            ->mapWithKeys(
                fn(ProductStatus $status) => [
                    $status->value => $status->label(),
                ],
            )
            ->all();
    }

    #[Computed]
    public function selectedStatus(): ?ProductStatus
    {
        return ProductStatus::tryFrom($this->status);
    }

    public function save(): void
    {
        try {
            $data = $this->validate();
        } catch (ValidationException $e) {
            $this->dispatch('wirekit:focus-invalid');
            throw $e;
        }

        $belongs = Subcategory::whereKey($data['subcategory_id'])->where('category_id', $data['category_id'])->exists();

        if (!$belongs) {
            $this->addError('subcategory_id', __('validation.custom.subcategory_id.exists'));
            return;
        }

        Product::create([
            'user_id' => auth()->id(),
            'category_id' => $data['category_id'],
            'subcategory_id' => $data['subcategory_id'],
            'name' => $data['product_name'],
            'slug' => Str::slug($data['product_name']) . '-' . Str::random(6),
            'description' => $data['product_description'],
            'price' => $data['price'],
            'status' => $data['status'],
            'images' => array_map(fn($p) => $p->store('products', 'public'), $this->photos),
        ]);

        $this->redirect(route('home'), navigate: true);
    }
};
?>

<x-wirekit::center class="min-h-screen px-4 py-8">
    <x-wirekit::stack gap="lg" class="w-full max-w-5xl">
        <x-wirekit::stack gap="xs" align="center">
            <x-wirekit::heading level="1" size="2xl" weight="bold" align="center">Vytvoriť
                produkt</x-wirekit::heading>
            <x-wirekit::text size="sm" intent="muted" align="center">
                Nahrajte fotografie, vyplňte údaje a skontrolujte náhľad.
            </x-wirekit::text>
        </x-wirekit::stack>

        <x-wirekit::card surface="outline">
            <x-wirekit::card.body class="p-5 sm:p-7">
                <x-wirekit::wizard :steps="['Fotografie', 'Údaje o produkte', 'Náhľad']">
                    <x-wirekit::wizard.step :index="1" :complete="$this->photosOk">
                        <x-wirekit::stack gap="md">
                            <x-wirekit::heading level="2" size="lg">Fotografie produktu</x-wirekit::heading>
                            <x-wirekit::file-upload id="photo-upload" wire:model="newPhotos" name="photos" multiple
                                accept="image/jpeg,image/png,image/webp"
                                label="Presuňte fotografie sem alebo kliknite pre výber"
                                hint="JPG, PNG alebo WebP. Max. 5 MB na fotografiu." />

                            <x-wirekit::text size="xs" intent="muted">
                                Minimálne 1, maximálne 10 fotografií ({{ count($photos) }}/10).
                            </x-wirekit::text>

                            <x-wirekit::text wire:loading wire:target="newPhotos" size="sm" intent="muted">
                                Nahrávam fotografie...
                            </x-wirekit::text>

                            @if ($errors->has('newPhotos.*') || $errors->has('photos'))
                                <p role="alert" class="text-sm text-red-600">
                                    {{ $errors->first('newPhotos.*') ?: $errors->first('photos') }}
                                </p>
                            @endif

                            @if ($photos)
                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                                    @foreach ($this->previews as $i => $preview)
                                        <div wire:key="photo-{{ $preview['id'] }}" class="relative aspect-square">
                                            <img src="{{ $preview['src'] }}" alt="{{ $preview['alt'] }}"
                                                class="h-full w-full rounded-lg object-cover" />

                                            <button type="button" wire:click="removePhoto({{ $i }})"
                                                aria-label="Odstrániť fotografiu"
                                                class="absolute right-1 top-1 flex size-6 items-center justify-center rounded-full bg-black/60 text-xs text-white hover:bg-black/80">
                                                ✕
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </x-wirekit::stack>
                    </x-wirekit::wizard.step>

                    <x-wirekit::wizard.step :index="2" :complete="$this->detailsOk">
                        <x-wirekit::stack gap="md">
                            <x-wirekit::heading level="2" size="lg">Údaje o produkte</x-wirekit::heading>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <x-wirekit::stack gap="md">
                                    <x-wirekit::input label="Názov produktu" name="product_name"
                                        wire:model.live.blur="product_name" placeholder="Napr. iPhone 15 Pro"
                                        required />

                                    <x-wirekit::textarea label="Popis produktu" name="product_description"
                                        wire:model.live.blur="product_description" placeholder="Popíšte produkt..."
                                        rows="6" required />

                                    <x-wirekit::input label="Cena (€)" name="price" type="number" min="0"
                                        wire:model.live.blur="price" placeholder="0" required />
                                </x-wirekit::stack>

                                <x-wirekit::stack gap="md">
                                    <x-wirekit::select label="Kategória" name="category_id"
                                        wire:model.live="category_id" placeholder="Vyber kategóriu" :options="$this->categories"
                                        required />

                                    <x-wirekit::select wire:key="sub-{{ $category_id ?: 'none' }}" label="Podkategória"
                                        name="subcategory_id" wire:model.live="subcategory_id"
                                        placeholder="{{ $category_id ? 'Vyber podkategóriu' : 'Najprv vyber kategóriu' }}"
                                        :options="$this->subcategories" :disabled="!$category_id" required />

                                    <x-wirekit::select label="Stav produktu" name="status" wire:model.live="status"
                                        placeholder="Vyber stav produktu" :options="$this->statuses" required />
                                </x-wirekit::stack>
                            </div>
                        </x-wirekit::stack>
                    </x-wirekit::wizard.step>

                    <x-wirekit::wizard.step :index="3">
                        @php($seller = auth()->user())
                        <x-wirekit::stack gap="md" align="center">
                            <x-wirekit::heading level="2" size="lg">Náhľad produktu</x-wirekit::heading>
                            <div class="w-full max-w-sm">
                                <x-wirekit::product-card :name="$product_name" :image="$this->previews[0]['src'] ?? null" :image-alt="$product_name"
                                    :price="$price" currency="EUR" :description="$product_description">
                                    <x-slot:action>
                                        <x-wirekit::stack gap="sm">
                                            <x-wirekit::row align="center" justify="between" gap="sm" wrap>
                                                <x-wirekit::badge intent="primary" size="sm">
                                                    {{ $this->categories[$category_id] ?? 'Bez kategórie' }}
                                                </x-wirekit::badge>

                                                @if ($this->selectedStatus)
                                                    <x-wirekit::badge :intent="$this->selectedStatus->color()" size="sm">
                                                        {{ $this->selectedStatus->label() }}
                                                    </x-wirekit::badge>
                                                @endif
                                            </x-wirekit::row>

                                            <x-wirekit::date-separator :date="now()" />

                                            <x-wirekit::card surface="flat" class="h-full">
                                                <x-wirekit::card.body>
                                                    <x-wirekit::stack gap="sm">
                                                        <x-wirekit::row align="center" gap="sm">
                                                            <x-wirekit::avatar :src="$seller?->avatar_url" :initials="$seller?->initials ?? 'P'"
                                                                :alt="$seller?->username ?? 'Neznámy predajca'" from-initials size="lg" />

                                                            <x-wirekit::stack gap="xs">
                                                                <x-wirekit::text weight="semibold" truncate>
                                                                    {{ $seller?->username ?? 'Neznámy predajca' }}
                                                                </x-wirekit::text>

                                                                <x-wirekit::row align="center" gap="xs">
                                                                    <x-wirekit::icon name="star" size="sm"
                                                                        color="var(--color-wk-warning)" />
                                                                    <x-wirekit::text size="sm" weight="medium">
                                                                        {{ number_format($seller?->average_rating ?? 0, 1, ',', '') }}
                                                                    </x-wirekit::text>
                                                                    <x-wirekit::text size="xs" intent="muted">
                                                                        ({{ $seller?->total_reviews ?? 0 }} hodnotení)
                                                                    </x-wirekit::text>
                                                                </x-wirekit::row>
                                                            </x-wirekit::stack>
                                                        </x-wirekit::row>

                                                        <x-wirekit::row align="center" gap="xs">
                                                            <x-wirekit::icon name="map-pin" size="sm" />
                                                            <x-wirekit::text size="xs" intent="muted">
                                                                {{ $seller?->location }}
                                                            </x-wirekit::text>
                                                        </x-wirekit::row>
                                                    </x-wirekit::stack>
                                                </x-wirekit::card.body>
                                            </x-wirekit::card>
                                        </x-wirekit::stack>
                                    </x-slot:action>
                                </x-wirekit::product-card>
                            </div>
                        </x-wirekit::stack>
                    </x-wirekit::wizard.step>
                    <x-slot:controls>
                        <x-wirekit::row justify="between" gap="sm" wrap class="mt-6">
                            <x-wirekit::button href="{{ route('home') }}" intent="neutral" surface="outline">
                                Zrušiť
                            </x-wirekit::button>

                            <x-wirekit::row gap="sm" wrap>
                                <x-wirekit::button type="button" surface="ghost" x-on:click="prev()"
                                    x-bind:hidden="isFirst ? true : null">Späť</x-wirekit::button>

                                <x-wirekit::button type="button" x-on:click="next()" x-bind:disabled="!canAdvance"
                                    x-bind:aria-disabled="canAdvance ? null : 'true'"
                                    x-bind:hidden="isLast ? true : null">Pokračovať</x-wirekit::button>

                                <x-wirekit::button type="button" intent="primary" wire:click="save"
                                    wire:loading.attr="disabled" wire:target="save"
                                    x-bind:hidden="isLast ? null : true">
                                    <span wire:loading.remove wire:target="save">Vytvoriť produkt</span>
                                    <span wire:loading wire:target="save">Ukladám...</span>
                                </x-wirekit::button>
                            </x-wirekit::row>
                        </x-wirekit::row>
                    </x-slot:controls>
                </x-wirekit::wizard>
            </x-wirekit::card.body>
        </x-wirekit::card>
    </x-wirekit::stack>
</x-wirekit::center>
