{{--
    A product's cover image, or a placeholder icon when it has none. Eager load `coverImage.media` to avoid extra queries.
    <x-admin.product-thumbnail :product="$product" size="sm" />
--}}
@props([
    'product',
    'size' => 'md',
])

@php
    $sizeClasses = match ($size) {
        'xs' => 'size-9 rounded-lg',
        'sm' => 'size-10 rounded-lg',
        'lg' => 'size-14 rounded-xl',
        default => 'size-12 rounded-xl',
    };
@endphp

@if ($product->coverImage)
    <img src="{{ $product->coverImage->media->url }}" alt="" loading="lazy" {{ $attributes->class([$sizeClasses, 'shrink-0 object-cover ring-1 ring-stone-200/60']) }} />
@else
    <span {{ $attributes->class([$sizeClasses, 'grid shrink-0 place-items-center bg-linear-to-br from-brand-50 to-brand-100 text-brand-600 ring-1 ring-brand-200/60']) }}>
        <x-admin.icon name="shirt" :class="in_array($size, ['xs', 'sm'], true) ? 'size-4' : 'size-5'" />
    </span>
@endif
