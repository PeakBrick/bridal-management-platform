<?php

use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

new #[Layout('layouts::guest')] #[Title('Sign in')] class extends Component {
    #[Validate('required|string|email')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $remember = false;

    /**
     * Attempt to sign the user in, throttling repeated failures per email and IP.
     */
    public function login(): void
    {
        $this->validate();

        $throttleKey = Str::transliterate(Str::lower($this->email).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            event(new Lockout(request()));

            throw ValidationException::withMessages([
                'email' => __('auth.throttle', [
                    'seconds' => RateLimiter::availableIn($throttleKey),
                    'minutes' => ceil(RateLimiter::availableIn($throttleKey) / 60),
                ]),
            ]);
        }

        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], $this->remember)) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($throttleKey);
        session()->regenerate();

        $this->redirectIntended(route('admin.dashboard'), navigate: true);
    }
};
?>

<div>
    <h1 class="text-2xl font-semibold tracking-tight text-stone-900">{{ __('Welcome back') }}</h1>
    <p class="mt-1 text-sm text-stone-500">{{ __('Sign in to manage your boutique.') }}</p>

    <form wire:submit="login" class="mt-8 flex flex-col gap-5">
        <x-admin.field :label="__('Email address')" for="email" name="email">
            <x-admin.input id="email" type="email" wire:model="email" autocomplete="email" autofocus placeholder="you@example.com" />
        </x-admin.field>

        <x-admin.field :label="__('Password')" for="password" name="password">
            <x-admin.input id="password" type="password" wire:model="password" autocomplete="current-password" />
        </x-admin.field>

        <x-admin.checkbox wire:model="remember" :label="__('Remember me')" />

        <x-admin.button type="submit" size="lg" class="w-full">
            <x-admin.spinner wire:loading wire:target="login" class="size-4" />
            {{ __('Sign in') }}
        </x-admin.button>
    </form>
</div>
