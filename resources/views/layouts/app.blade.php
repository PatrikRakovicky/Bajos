<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? config('app.name') }}</title>
    @wirekitThemeScript
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @wirekitStyles
    <x-wirekit::fonts />
</head>

<body>
    @persist('navbar')
        <livewire:navbar />
    @endpersist
    {{ $slot }}

    @wirekitScripts
    @livewireScripts
    <x-wirekit::toast-region />
    @auth
        @persist('chat')
            <livewire:chat />
        @endpersist
    @endauth
</body>

</html>
