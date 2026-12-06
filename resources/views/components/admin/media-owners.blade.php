<div {{ $attributes->class(['flex flex-wrap gap-1.5']) }}>
    @forelse ($owners as $owner)
        @if ($ownerUrl = $urlFor($owner))
            <a wire:key="media-owner-{{ $owner->getMorphClass() }}-{{ $owner->getKey() }}" href="{{ $ownerUrl }}" wire:navigate>
                <x-admin.badge variant="brand">{{ $labelFor($owner) }}</x-admin.badge>
            </a>
        @else
            <x-admin.badge wire:key="media-owner-{{ $owner->getMorphClass() }}-{{ $owner->getKey() }}" variant="neutral">{{ $labelFor($owner) }}</x-admin.badge>
        @endif
    @empty
        <span class="text-stone-400">{{ $emptyText ?: __('Not in use') }}</span>
    @endforelse
</div>
