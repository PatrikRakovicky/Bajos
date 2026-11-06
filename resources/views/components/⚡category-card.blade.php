<?php

use App\Models\Category;
use Livewire\Component;

new class extends Component {
    public Category $category;
};
?>

<x-wirekit::card :href="route('category.show', $category->slug)" surface="outline" class="h-full transition-shadow duration-200 hover:shadow-xl">
    <x-wirekit::card.body class="p-4 sm:p-5">
        <x-wirekit::stack gap="md" align="start">
            <x-wirekit::card surface="flat" class="w-11 h-11 rounded-xl transition-colors hover:bg-primary">
                <x-wirekit::center class="h-full w-full text-foreground transition-colors hover:text-primary-foreground">
                    <x-wirekit::icon :name="$category->category_icon ?? 'squares-2x2'" size="lg" />
                </x-wirekit::center>
            </x-wirekit::card>

            <x-wirekit::heading level="3" size="md" weight="semibold">
                {{ $category->category_name }}
            </x-wirekit::heading>
        </x-wirekit::stack>
    </x-wirekit::card.body>
</x-wirekit::card>
