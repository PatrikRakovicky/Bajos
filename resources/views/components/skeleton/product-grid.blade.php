@props(['count' => 8])

<div {{ $attributes->class(['grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4']) }}>
    @for ($i = 0; $i < $count; $i++)
        <x-skeleton.product-card />
    @endfor
</div>
