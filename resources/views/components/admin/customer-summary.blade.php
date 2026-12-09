{{--
    A customer's name over their type and primary contact details. Load them with `Customer::query()->withPrimaryContacts()`.
    <x-admin.customer-summary :customer="$customer" />
--}}
@props([
    'customer',
])

@php
    $primaryEmail = $customer->emails->first();
    $primaryPhone = $customer->phones->first();
@endphp

<span {{ $attributes->class(['block min-w-0 flex-1']) }}>
    <span class="block truncate text-sm font-medium text-stone-900">{{ $customer->name }}</span>
    <span class="block truncate text-xs text-stone-500">
        {{ $customer->type->label() }}
        @if ($primaryEmail) · {{ $primaryEmail->email_address }} @endif
        @if ($primaryPhone) · {{ trim(($primaryPhone->country?->dial_code ?? '').' '.$primaryPhone->phone) }} @endif
    </span>
</span>
