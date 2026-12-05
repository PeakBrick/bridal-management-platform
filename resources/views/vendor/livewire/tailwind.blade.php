@php
    if (! isset($scrollTo)) {
        $scrollTo = 'body';
    }

    $scrollIntoViewJsSnippet = ($scrollTo !== false)
        ? <<<JS
           (\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}')).scrollIntoView()
        JS
        : '';

    $pageName = $paginator->getPageName();
    $pageButton = 'inline-grid h-8 min-w-8 place-items-center rounded-lg px-2 text-sm font-medium tabular-nums transition';
@endphp

<div>
    @if ($paginator->hasPages())
        <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex items-center justify-between gap-4">
            <p class="text-sm text-stone-500">
                {!! __('Showing') !!}
                <span class="font-medium text-stone-800">{{ $paginator->firstItem() }}</span>
                {!! __('to') !!}
                <span class="font-medium text-stone-800">{{ $paginator->lastItem() }}</span>
                {!! __('of') !!}
                <span class="font-medium text-stone-800">{{ $paginator->total() }}</span>
            </p>

            <div class="flex items-center gap-1">
                @if ($paginator->onFirstPage())
                    <span class="{{ $pageButton }} cursor-default text-stone-300" aria-disabled="true" aria-label="{{ __('pagination.previous') }}">
                        <x-admin.icon name="chevron-left" class="size-4" />
                    </span>
                @else
                    <button type="button" wire:click="previousPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="{{ $pageButton }} text-stone-600 hover:bg-stone-100" aria-label="{{ __('pagination.previous') }}">
                        <x-admin.icon name="chevron-left" class="size-4" />
                    </button>
                @endif

                <div class="hidden items-center gap-1 sm:flex">
                    @foreach ($elements as $element)
                        @if (is_string($element))
                            <span class="{{ $pageButton }} cursor-default text-stone-400" aria-disabled="true">{{ $element }}</span>
                        @endif

                        @if (is_array($element))
                            @foreach ($element as $page => $url)
                                <span wire:key="paginator-{{ $pageName }}-page{{ $page }}">
                                    @if ($page == $paginator->currentPage())
                                        <span aria-current="page" class="{{ $pageButton }} bg-brand-500 text-white shadow-sm shadow-brand-500/25">{{ $page }}</span>
                                    @else
                                        <button type="button" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" class="{{ $pageButton }} text-stone-600 hover:bg-stone-100" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">
                                            {{ $page }}
                                        </button>
                                    @endif
                                </span>
                            @endforeach
                        @endif
                    @endforeach
                </div>

                @if ($paginator->hasMorePages())
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" x-on:click="{{ $scrollIntoViewJsSnippet }}" wire:loading.attr="disabled" class="{{ $pageButton }} text-stone-600 hover:bg-stone-100" aria-label="{{ __('pagination.next') }}">
                        <x-admin.icon name="chevron-right" class="size-4" />
                    </button>
                @else
                    <span class="{{ $pageButton }} cursor-default text-stone-300" aria-disabled="true" aria-label="{{ __('pagination.next') }}">
                        <x-admin.icon name="chevron-right" class="size-4" />
                    </span>
                @endif
            </div>
        </nav>
    @endif
</div>
