<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name', 'Laravel') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="grid min-h-full font-sans lg:grid-cols-2">
        <main class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-sm">
                <div class="mb-10 flex items-center gap-2.5">
                    <span class="grid size-9 place-items-center rounded-xl bg-linear-to-br from-brand-400 to-brand-600 text-white shadow-sm shadow-brand-500/30">
                        <x-admin.icon name="gem" class="size-5" />
                    </span>
                    <span class="text-lg font-semibold tracking-tight text-stone-900">{{ config('app.name') }}</span>
                </div>

                {{ $slot }}
            </div>
        </main>

        <aside class="relative hidden overflow-hidden bg-linear-to-br from-brand-400 via-brand-500 to-brand-700 lg:block" aria-hidden="true">
            <div class="absolute -top-24 -right-24 size-96 rounded-full bg-white/10 blur-2xl"></div>
            <div class="absolute bottom-0 -left-16 size-80 rounded-full bg-brand-300/30 blur-3xl"></div>

            <div class="relative flex h-full flex-col justify-end p-14 text-white">
                <x-admin.icon name="sparkles" class="size-8 opacity-80" />
                <p class="mt-6 max-w-md text-3xl font-semibold tracking-tight">{{ __('Every gown, fitting and rental in one calm place.') }}</p>
                <p class="mt-3 max-w-md text-brand-100">{{ __('Track orders, inventory, customers and cash flow without the spreadsheet juggling.') }}</p>
            </div>
        </aside>

        <x-admin.toaster />

        @livewireScripts
    </body>
</html>
