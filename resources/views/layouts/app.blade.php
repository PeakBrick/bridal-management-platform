@php
    $navigation = [
        __('Overview') => [
            ['label' => __('Dashboard'), 'route' => 'admin.dashboard', 'icon' => 'layout-dashboard'],
            ['label' => __('Orders'), 'route' => 'admin.orders', 'icon' => 'shopping-bag'],
            ['label' => __('Categories'), 'route' => 'admin.product-categories', 'icon' => 'package'],
            ['label' => __('Gallery'), 'route' => 'admin.gallery', 'icon' => 'image'],
            ['label' => __('Products'), 'route' => 'admin.products', 'icon' => 'shirt'],
            ['label' => __('Customers'), 'route' => 'admin.customers', 'icon' => 'users'],
            ['label' => __('Tasks'), 'route' => 'admin.tasks', 'icon' => 'kanban'],
        ],
        __('Measurements') => [
            ['label' => __('Templates'), 'route' => 'admin.measurement-templates', 'icon' => 'file-text'],
            ['label' => __('Fields'), 'route' => 'admin.measurement-fields', 'icon' => 'sliders'],
        ],
        __('Finance') => [
            ['label' => __('Transactions'), 'route' => 'admin.transactions', 'icon' => 'wallet'],
            ['label' => __('Vendors'), 'route' => 'admin.vendors', 'icon' => 'truck'],
        ],
        __('System') => [
            ['label' => __('UI Kit'), 'route' => 'admin.ui-kit', 'icon' => 'layers'],
        ],
    ];

    $quickLinks = collect($navigation)->flatten(1)->map(fn (array $item): array => [
        'label' => $item['label'],
        'url' => route($item['route']),
    ])->values();

    $currentUser = auth()->user();
    $userName = $currentUser?->full_name ?? __('Admin');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="min-h-full font-sans" x-data="{ sidebarOpen: false }" x-on:keydown.escape.window="sidebarOpen = false">
        {{-- Mobile sidebar backdrop --}}
        <div x-show="sidebarOpen" x-cloak x-transition.opacity x-on:click="sidebarOpen = false" class="fixed inset-0 z-40 bg-stone-950/30 backdrop-blur-[2px] lg:hidden"></div>

        {{-- Sidebar --}}
        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-68 -translate-x-full flex-col border-r border-stone-200/60 bg-stone-50 transition-transform duration-300 lg:translate-x-0"
            :class="sidebarOpen && 'translate-x-0 shadow-2xl'"
        >
            <div class="flex h-18 items-center gap-2.5 px-6">
                <span class="grid size-9 place-items-center rounded-xl bg-linear-to-br from-brand-400 to-brand-600 text-white shadow-sm shadow-brand-500/30">
                    <x-admin.icon name="gem" class="size-5" />
                </span>
                <span class="text-lg font-semibold tracking-tight text-stone-900">{{ config('app.name') }}</span>
            </div>

            <nav class="flex-1 overflow-y-auto px-4 pt-2 pb-6 scrollbar-thin" aria-label="{{ __('Main') }}">
                @foreach ($navigation as $section => $items)
                    <div @class(['mt-6' => ! $loop->first])>
                        <p class="px-3 pb-2 text-[0.6875rem] font-semibold tracking-wider text-stone-400 uppercase">{{ $section }}</p>
                        <div class="flex flex-col gap-1">
                            @foreach ($items as $item)
                                <x-admin.nav-item :href="route($item['route'])" :icon="$item['icon']" :active="request()->routeIs($item['route'], $item['route'].'.*')">
                                    {{ $item['label'] }}
                                </x-admin.nav-item>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            <div class="m-4 rounded-2xl bg-linear-to-br from-brand-500 to-brand-600 p-4 text-white shadow-lg shadow-brand-500/20">
                <x-admin.icon name="sparkles" class="size-5 opacity-80" />
                <p class="mt-2 text-sm font-semibold">{{ __('Fittings this week') }}</p>
                <p class="mt-0.5 text-xs text-brand-100">{{ __('Keep the task board up to date so the team knows what is next.') }}</p>
                <a href="{{ route('admin.tasks') }}" wire:navigate class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-white hover:underline">
                    {{ __('Open board') }} <x-admin.icon name="chevron-right" class="size-3.5" />
                </a>
            </div>
        </aside>

        <div class="lg:pl-68">
            {{-- Top bar --}}
            <header class="sticky top-0 z-30 border-b border-stone-200/60 bg-canvas/85 backdrop-blur-md">
                <div class="flex h-18 items-center gap-3 px-4 sm:px-6 lg:px-8">
                    <button type="button" x-on:click="sidebarOpen = true" class="-ml-1 rounded-lg p-2 text-stone-500 hover:bg-stone-100 lg:hidden">
                        <span class="sr-only">{{ __('Open navigation') }}</span>
                        <x-admin.icon name="menu" />
                    </button>

                    {{-- Quick jump: filters the navigation as you type --}}
                    <div
                        class="relative w-full max-w-md"
                        x-data="{ query: '', open: false, links: @js($quickLinks), highlighted: 0,
                            get results() { return this.links.filter((link) => link.label.toLowerCase().includes(this.query.toLowerCase())) },
                            go() { const link = this.results[this.highlighted]; if (link) { Livewire.navigate(link.url); this.open = false; this.query = '' } } }"
                        x-on:keydown.slash.window="if (! $event.target.closest('input, textarea, select, [contenteditable]')) { $event.preventDefault(); $refs.search.focus() }"
                        x-on:click.outside="open = false"
                    >
                        <x-admin.input
                            icon="search"
                            type="search"
                            x-ref="search"
                            x-model="query"
                            x-on:focus="open = true"
                            x-on:input="open = true; highlighted = 0"
                            x-on:keydown.down.prevent="highlighted = Math.min(highlighted + 1, results.length - 1)"
                            x-on:keydown.up.prevent="highlighted = Math.max(highlighted - 1, 0)"
                            x-on:keydown.enter.prevent="go()"
                            x-on:keydown.escape="open = false; $el.blur()"
                            placeholder="{{ __('Jump to…') }}"
                            aria-label="{{ __('Jump to a page') }}"
                            class="pr-10"
                        />
                        <kbd class="pointer-events-none absolute top-1/2 right-3 hidden -translate-y-1/2 rounded-md border border-stone-200 bg-stone-50 px-1.5 text-[0.6875rem] font-medium text-stone-400 sm:block">/</kbd>

                        <div x-show="open && results.length" x-cloak x-transition.opacity.duration.100ms class="absolute inset-x-0 top-full z-40 mt-2 rounded-xl bg-white p-1.5 shadow-lg ring-1 ring-stone-900/8">
                            <template x-for="(link, index) in results" :key="link.url">
                                <a :href="link.url" wire:navigate x-on:mouseenter="highlighted = index" x-on:click="open = false; query = ''" class="flex items-center justify-between rounded-lg px-3 py-2 text-sm text-stone-700" :class="highlighted === index && 'bg-brand-50 text-brand-800'">
                                    <span x-text="link.label"></span>
                                    <x-admin.icon name="chevron-right" class="size-4 opacity-40" />
                                </a>
                            </template>
                        </div>
                    </div>

                    <div class="ml-auto flex items-center gap-2">
                        <x-admin.dropdown width="w-60">
                            <x-slot:trigger>
                                <button type="button" class="flex items-center gap-3 rounded-xl p-1.5 pr-2 transition hover:bg-white hover:shadow-xs">
                                    <x-admin.avatar :name="$userName" />
                                    <span class="hidden text-left sm:block">
                                        <span class="block text-sm font-semibold text-stone-900">{{ $userName }}</span>
                                        <span class="block text-xs text-stone-500">{{ $currentUser?->email ?? __('Administrator') }}</span>
                                    </span>
                                    <x-admin.icon name="chevron-down" class="hidden size-4 text-stone-400 sm:block" />
                                </button>
                            </x-slot:trigger>

                            <x-admin.dropdown.item icon="layout-dashboard" :href="route('admin.dashboard')" wire:navigate>{{ __('Dashboard') }}</x-admin.dropdown.item>
                            <x-admin.dropdown.item icon="kanban" :href="route('admin.tasks')" wire:navigate>{{ __('My tasks') }}</x-admin.dropdown.item>
                            <x-admin.dropdown.item icon="layers" :href="route('admin.ui-kit')" wire:navigate>{{ __('UI kit') }}</x-admin.dropdown.item>
                            <x-admin.dropdown.separator />
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <x-admin.dropdown.item type="submit" icon="log-out" variant="danger">{{ __('Sign out') }}</x-admin.dropdown.item>
                            </form>
                        </x-admin.dropdown>
                    </div>
                </div>
            </header>

            <main class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {{ $slot }}
            </main>
        </div>

        <x-admin.toaster />

        @livewireScripts
    </body>
</html>
