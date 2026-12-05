{{-- @param array<string, string|null> $items  Label => URL; the last item is the current page. --}}
@props([
    'items' => [],
])

<nav aria-label="{{ __('Breadcrumb') }}" {{ $attributes }}>
    <ol class="flex flex-wrap items-center gap-1.5 text-sm">
        @foreach ($items as $label => $url)
            <li class="flex items-center gap-1.5">
                @unless ($loop->first)
                    <x-admin.icon name="chevron-right" class="size-3.5 text-stone-300" />
                @endunless

                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" wire:navigate class="text-stone-500 transition hover:text-stone-900">{{ $label }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" @endif class="font-medium text-stone-800">{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
