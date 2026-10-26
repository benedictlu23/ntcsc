<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" x-data="tallstackui_darkTheme()">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <tallstackui:script />
        @livewireStyles
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased min-h-screen overflow-x-hidden"
          x-cloak
          x-data="{ name: @js(auth()->user()->name) }"
          x-on:name-updated.window="name = $event.detail.name"
          x-bind:class="{ 'dark bg-gray-800': darkTheme, 'bg-gray-100': !darkTheme }">
    <x-ts-layout>
        <x-slot:top>
            <x-ts-dialog />
            <x-ts-toast />
        </x-slot:top>
        <x-slot:header>
            <x-ts-layout.header>
                <x-slot:right>
                    <x-ts-dropdown>
                        <x-slot:action>
                            <div>
                                <button class="cursor-pointer flex items-center gap-1.5 py-1 px-2 rounded-lg hover:bg-gray-100 dark:hover:bg-gray-700 transition" x-on:click="show = !show">
                                    <span class="text-sm sm:text-base font-semibold text-primary-500 max-w-[140px] sm:max-w-[200px] truncate" x-text="name"></span>
                                </button>
                            </div>
                        </x-slot:action>
                        <x-slot:header>
                            <x-ts-theme-switch block />
                        </x-slot:header>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-ts-dropdown.items :text="__('Profile')" :href="route('user.profile')" />
                            <x-ts-dropdown.items :text="__('Logout')" onclick="event.preventDefault(); this.closest('form').submit();" separator />
                        </form>
                    </x-ts-dropdown>
                </x-slot:right>
            </x-ts-layout.header>
        </x-slot:header>
        <x-slot:menu>
            <x-ts-side-bar smart collapsible>
                <x-slot:brand>
                    <div class="my-3 flex items-center justify-center p-2">
                        <img src="{{ asset('/assets/images/logo.png') }}" class="w-28 sm:w-36 h-auto object-contain" alt="Logo" />
                    </div>
                </x-slot:brand>
                <x-slot:brand-collapsed>
                    <div class="my-3 flex items-center justify-center p-1">
                        <img src="{{ asset('/assets/images/logo.png') }}" class="w-12 sm:w-14 h-auto object-contain" alt="Logo" />
                    </div>
                </x-slot:brand-collapsed>
                {{-- <x-ts-side-bar.item text="Dashboard" icon="home" :route="route('dashboard')" /> --}}
                <x-ts-side-bar.item text="Derby" icon="trophy" :route="route('derby-summary')" />
                <x-ts-side-bar.item text="Entries" icon="ticket" :route="route('entries-tab')" />
                <x-ts-side-bar.item text="Match-ups" icon="users" :route="route('match-tab')" />
                <x-ts-side-bar.item text="Schedule" icon="clock" :route="route('schedule-summary')" />
                <x-ts-side-bar.item text="Scoring" icon="presentation-chart-bar" :route="route('scoring-dashboard')" />
                <x-ts-side-bar.item text="Standings" icon="chart-bar" :route="route('standings-tab')" />
                <x-ts-side-bar.item text="Gallera Monitor" icon="tv" :route="route('gallera-monitor')" />
                <x-ts-side-bar.item text="Users" icon="key" :route="route('users.index')" />
                {{-- <x-ts-side-bar.item text="Welcome Page" icon="arrow-uturn-left" :route="route('welcome')" /> --}}
            </x-ts-side-bar>
        </x-slot:menu>
        {{ $slot }}
    </x-ts-layout>
    @livewireScripts
    </body>
</html>
