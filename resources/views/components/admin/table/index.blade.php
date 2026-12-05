{{-- Data table shell. Put header cells in the `head` slot and rows in the default slot. --}}
<div {{ $attributes->class(['overflow-x-auto scrollbar-thin']) }}>
    <table class="w-full text-left text-sm">
        @isset($head)
            <thead class="border-y border-stone-100 bg-stone-50/70">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset

        <tbody class="divide-y divide-stone-100">
            {{ $slot }}
        </tbody>
    </table>
</div>
