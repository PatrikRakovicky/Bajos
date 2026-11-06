<?php

use Livewire\Component;

new class extends Component {};
?>

<x-wirekit::navbar :sticky="true" class="px-4 sm:px-6 lg:px-8">
    <x-slot:brand>
        <x-wirekit::brand logo="/svg/bajos-logo.svg" darkLogo="/svg/bajos-logo-dark.svg"
            aria-label="Bajoš domov" href="/" size="md" />
    </x-slot:brand>

    <div class="min-w-0 flex-1 px-4 sm:px-6">
        <div class="relative w-full">
            <x-wirekit::input aria-label="Hľadať" name="hladat" type="search" placeholder="Názov produktu"
                class="w-full pr-12" />

            <div class="absolute inset-y-0 right-1 flex items-center">
                <x-wirekit::button type="button" intent="neutral" surface="ghost" size="sm" aria-label="Hľadať"
                    class="h-8 w-8 p-0">
                    <x-slot:iconLeft>
                        <x-wirekit::icon name="search" size="sm" />
                    </x-slot:iconLeft>
                </x-wirekit::button>
            </div>
        </div>
    </div>

    <x-slot:actions>
        <div class="flex shrink-0 items-center gap-2">
            <x-wirekit::theme-controller size="md" />

            <x-wirekit::button href="{{ route('login') }}" type="button" intent="neutral" size="sm">
                Prihlásiť sa
            </x-wirekit::button>

            <x-wirekit::button href="{{ route('register') }}" type="button" size="sm">
                Registrovať sa
            </x-wirekit::button>
        </div>
    </x-slot:actions>
</x-wirekit::navbar>
