<?php

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {};
?>

<x-wirekit::stack>
    <x-wirekit::container max="xl" class="py-8 sm:py-10">
        <x-wirekit::stack gap="xl">
            <x-wirekit::heading :level="2" size="3xl" weight="bold">
                Vitaj, {{ Auth::user()->username }}
            </x-wirekit::heading>

            <x-wirekit::stats cols="3" stagger>
                <x-wirekit::stat label="Celkový počet používateľov" :value="User::count()" icon="users"
                    description="Registrovaní používateľovia" animate animateIn="slide-up" />
            </x-wirekit::stats>
        </x-wirekit::stack>
    </x-wirekit::container>
</x-wirekit::stack>
