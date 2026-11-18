<?php

use Livewire\Component;
use Illuminate\Support\Facades\Auth;

new class extends Component {};
?>

<x-wirekit::container max="xl" class="sm:py-10">
    <x-wirekit::heading :level="2" size="3xl">Vitaj, {{ Auth::user()->username }}</x-wirekit::heading>
</x-wirekit::container>
