{{--
    Toast stack, rendered once in the layout. Trigger a toast from Livewire with
    `$this->dispatch('toast', message: 'Saved', variant: 'success')` or from Alpine with
    `$dispatch('toast', { message: 'Saved', variant: 'success' })`.
    To show one after a redirect, flash it: `session()->flash('toast', ['message' => 'Saved', 'variant' => 'success'])`.
--}}
<div
    x-data="{
        toasts: [],
        add(detail) {
            const id = Date.now() + Math.random();
            this.toasts.push({ id, message: detail.message ?? '', title: detail.title ?? null, variant: detail.variant ?? 'success' });
            setTimeout(() => this.remove(id), detail.duration ?? 4000);
        },
        remove(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        },
    }"
    x-on:toast.window="add($event.detail)"
    @if (session()->has('toast')) x-init="add(@js(session('toast')))" @endif
    aria-live="polite"
    class="pointer-events-none fixed inset-x-4 bottom-4 z-[60] flex flex-col items-end gap-2 sm:inset-x-auto sm:right-6 sm:bottom-6 sm:w-96"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-end="translate-x-4 opacity-0"
            class="pointer-events-auto flex w-full animate-toast-in items-start gap-3 rounded-xl bg-stone-900 p-4 text-sm text-white shadow-xl shadow-stone-900/20"
        >
            <span
                class="mt-0.5 grid size-5 shrink-0 place-items-center rounded-full"
                :class="{
                    'bg-emerald-500': toast.variant === 'success',
                    'bg-rose-500': toast.variant === 'danger',
                    'bg-amber-500': toast.variant === 'warning',
                    'bg-sky-500': toast.variant === 'info',
                }"
            >
                <x-admin.icon name="check" class="size-3" stroke-width="3" x-show="toast.variant === 'success'" />
                <x-admin.icon name="x" class="size-3" stroke-width="3" x-show="toast.variant === 'danger'" />
                <span x-show="['warning', 'info'].includes(toast.variant)" class="text-[0.6875rem] font-bold">!</span>
            </span>

            <div class="min-w-0 flex-1">
                <p x-show="toast.title" x-text="toast.title" class="font-semibold"></p>
                <p x-text="toast.message" class="text-stone-300" :class="{ 'text-white': ! toast.title }"></p>
            </div>

            <button type="button" x-on:click="remove(toast.id)" class="-m-1 rounded-md p-1 text-stone-400 transition hover:text-white">
                <span class="sr-only">{{ __('Dismiss') }}</span>
                <x-admin.icon name="x" class="size-4" />
            </button>
        </div>
    </template>
</div>
