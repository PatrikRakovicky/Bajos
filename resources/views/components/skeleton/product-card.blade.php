<article aria-hidden="true" {{ $attributes->class(['flex flex-col overflow-hidden rounded-(--radius-wk-lg) border border-(--color-wk-border)']) }}>
    <x-skeleton.block class="aspect-square w-full" rounded="none" />

    <div class="flex flex-1 flex-col gap-3 p-4">
        <x-skeleton.block class="h-4 w-3/4" />
        <x-skeleton.block class="h-5 w-1/3" />
        <x-wirekit::skeleton.text :lines="2" />

        <div class="flex items-center justify-between gap-2 pt-1">
            <x-skeleton.block class="h-5 w-20" rounded="full" />
            <x-skeleton.block class="h-3 w-16" />
        </div>

        <div class="flex items-center gap-3 rounded-(--radius-wk-md) bg-(--color-wk-bg-subtle) p-3">
            <x-skeleton.block class="size-10" rounded="full" />
            <div class="flex flex-1 flex-col gap-2">
                <x-skeleton.block class="h-3 w-2/3" />
                <x-skeleton.block class="h-3 w-1/2" />
            </div>
        </div>
    </div>
</article>
