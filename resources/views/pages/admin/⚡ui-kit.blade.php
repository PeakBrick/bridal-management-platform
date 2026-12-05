<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('UI Kit')] class extends Component {
    public string $demoName = '';

    public string $demoEmail = '';

    public string $demoCategory = '';

    public string $demoNotes = '';

    public bool $demoNotify = true;

    public bool $demoTerms = false;

    public string $demoView = 'week';

    /**
     * Validate the demo form so the error states can be previewed.
     */
    public function submitDemo(): void
    {
        $this->validate([
            'demoName' => ['required', 'min:3'],
            'demoEmail' => ['required', 'email'],
            'demoCategory' => ['required'],
            'demoTerms' => ['accepted'],
        ], attributes: [
            'demoName' => __('name'),
            'demoEmail' => __('email'),
            'demoCategory' => __('category'),
            'demoTerms' => __('terms'),
        ]);

        $this->dispatch('toast', title: __('Looks good'), message: __('The demo form passed validation.'), variant: 'success');
    }
};
?>

<div class="flex flex-col gap-8">
    <x-admin.page-header :title="__('UI Kit')" :description="__('Every building block of the admin panel in one place. Components live in resources/views/components/admin.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('System') => null, __('UI Kit') => null]" />
        </x-slot:breadcrumbs>
    </x-admin.page-header>

    {{-- Buttons --}}
    <x-admin.card :title="__('Buttons')" description="x-admin.button · variant, size, icon, icon-trailing, square, href">
        <div class="flex flex-col gap-5">
            <div class="flex flex-wrap items-center gap-3">
                <x-admin.button>{{ __('Primary') }}</x-admin.button>
                <x-admin.button variant="secondary">{{ __('Secondary') }}</x-admin.button>
                <x-admin.button variant="soft">{{ __('Soft') }}</x-admin.button>
                <x-admin.button variant="ghost">{{ __('Ghost') }}</x-admin.button>
                <x-admin.button variant="danger">{{ __('Danger') }}</x-admin.button>
                <x-admin.button variant="ghost-danger">{{ __('Ghost danger') }}</x-admin.button>
                <x-admin.button disabled>{{ __('Disabled') }}</x-admin.button>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <x-admin.button size="sm" icon="plus">{{ __('Small') }}</x-admin.button>
                <x-admin.button icon="plus">{{ __('Medium') }}</x-admin.button>
                <x-admin.button size="lg" icon-trailing="chevron-right">{{ __('Large') }}</x-admin.button>
                <x-admin.button variant="secondary" square icon="pencil" :aria-label="__('Edit')" />
                <x-admin.button variant="ghost" square icon="ellipsis" :aria-label="__('More')" />
                <x-admin.button variant="secondary">
                    <x-admin.spinner class="size-4" /> {{ __('Loading') }}
                </x-admin.button>
            </div>
        </div>
    </x-admin.card>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Badges & avatars --}}
        <x-admin.card :title="__('Badges & avatars')" description="x-admin.badge · x-admin.avatar">
            <div class="flex flex-col gap-5">
                <div class="flex flex-wrap gap-2">
                    @foreach (['neutral', 'brand', 'success', 'warning', 'danger', 'info'] as $variant)
                        <x-admin.badge wire:key="badge-{{ $variant }}" :variant="$variant">{{ ucfirst($variant) }}</x-admin.badge>
                    @endforeach
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Enums\OrderStatus::cases() as $status)
                        <x-admin.badge wire:key="status-badge-{{ $status->value }}" :variant="$status->color()" dot>{{ $status->label() }}</x-admin.badge>
                    @endforeach
                    <x-admin.badge variant="brand" icon="rotate-ccw">{{ __('Rental') }}</x-admin.badge>
                </div>
                <div class="flex items-center gap-3">
                    <x-admin.avatar name="Amara Okafor" size="xs" />
                    <x-admin.avatar name="Grace Achieng" size="sm" />
                    <x-admin.avatar name="Sophie Laurent" />
                    <x-admin.avatar name="Priya Shah" size="lg" />
                    <div class="flex -space-x-2">
                        @foreach (['Lena Brooks', 'Maya Chen', 'Zara Ali', 'Ruth Mensah'] as $person)
                            <x-admin.avatar wire:key="stack-{{ $loop->index }}" :name="$person" size="sm" />
                        @endforeach
                    </div>
                </div>
            </div>
        </x-admin.card>

        {{-- Alerts --}}
        <x-admin.card :title="__('Alerts')" description="x-admin.alert · variant, title, dismissible">
            <div class="flex flex-col gap-3">
                <x-admin.alert variant="info" :title="__('Heads up')">{{ __('Three rentals are due back tomorrow.') }}</x-admin.alert>
                <x-admin.alert variant="success">{{ __('Deposit refunded to the customer.') }}</x-admin.alert>
                <x-admin.alert variant="warning" dismissible>{{ __('The ivory gown is still at the cleaner.') }}</x-admin.alert>
                <x-admin.alert variant="danger" :title="__('Overdue')">{{ __('Order #128 should have been returned 2 days ago.') }}</x-admin.alert>
            </div>
        </x-admin.card>
    </div>

    {{-- Stat cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat-card highlight :label="__('Highlighted')" :value="Number::currency(48250, precision: 0)" icon="wallet" :trend="12.4" />
        <x-admin.stat-card :label="__('Negative trend')" value="312" icon="shopping-bag" :trend="-3.2" />
        <x-admin.stat-card :label="__('No trend')" value="87%" icon="shirt" />
        <x-admin.stat-card :label="__('With slot')" value="24" icon="rotate-ccw">
            <x-admin.badge variant="danger" dot class="absolute right-5 bottom-5">{{ __('3 overdue') }}</x-admin.badge>
        </x-admin.stat-card>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Forms --}}
        <x-admin.card :title="__('Form controls')" :description="__('Submit empty to preview validation errors.')">
            <form wire:submit="submitDemo" class="grid gap-4 sm:grid-cols-2">
                <x-admin.field :label="__('Name')" for="demo-name" name="demoName" required>
                    <x-admin.input id="demo-name" wire:model="demoName" placeholder="Jane Doe" />
                </x-admin.field>

                <x-admin.field :label="__('Email')" for="demo-email" name="demoEmail" required>
                    <x-admin.input id="demo-email" type="email" icon="mail" wire:model="demoEmail" placeholder="jane@example.com" />
                </x-admin.field>

                <x-admin.field :label="__('Category')" for="demo-category" name="demoCategory" required>
                    <x-admin.select id="demo-category" wire:model="demoCategory" :options="['gowns' => 'Gowns', 'suits' => 'Suits', 'veils' => 'Veils']" :placeholder="__('Choose…')" />
                </x-admin.field>

                <x-admin.field :label="__('Price')" for="demo-price" :hint="__('With a currency prefix.')">
                    <x-admin.input id="demo-price" type="number" :prefix="config('app.currency')" placeholder="0.00" />
                </x-admin.field>

                <x-admin.field :label="__('Notes')" for="demo-notes" class="sm:col-span-2">
                    <x-admin.textarea id="demo-notes" wire:model="demoNotes" rows="3" :placeholder="__('Anything else…')" />
                </x-admin.field>

                <div class="flex flex-col gap-4 sm:col-span-2">
                    <x-admin.toggle wire:model="demoNotify" :label="__('Email notifications')" :description="__('Send a reminder the day before pick-up.')" class="w-full" />
                    <x-admin.field name="demoTerms">
                        <x-admin.checkbox wire:model="demoTerms" :label="__('I agree to the rental terms')" :description="__('Deposits are refunded on return.')" />
                    </x-admin.field>
                </div>

                <div class="flex justify-end gap-2 sm:col-span-2">
                    <x-admin.button variant="secondary" wire:click="$set('demoName', ''); $set('demoEmail', '')">{{ __('Reset') }}</x-admin.button>
                    <x-admin.button type="submit">
                        <x-admin.spinner wire:loading wire:target="submitDemo" class="size-4" />
                        {{ __('Submit') }}
                    </x-admin.button>
                </div>
            </form>
        </x-admin.card>

        {{-- Overlays --}}
        <div class="flex flex-col gap-6">
            <x-admin.card :title="__('Overlays & feedback')" description="x-admin.modal · x-admin.drawer · x-admin.dropdown · toasts">
                <div class="flex flex-wrap items-center gap-3">
                    <x-admin.button variant="secondary" icon="layers" x-on:click="$dispatch('open-modal', { name: 'ui-kit-modal' })">{{ __('Open modal') }}</x-admin.button>
                    <x-admin.button variant="secondary" icon="chevron-left" x-on:click="$dispatch('open-modal', { name: 'ui-kit-drawer' })">{{ __('Open drawer') }}</x-admin.button>

                    <x-admin.dropdown>
                        <x-slot:trigger>
                            <x-admin.button variant="secondary" icon-trailing="chevron-down">{{ __('Dropdown') }}</x-admin.button>
                        </x-slot:trigger>

                        <x-admin.dropdown.item icon="pencil">{{ __('Edit') }}</x-admin.dropdown.item>
                        <x-admin.dropdown.item icon="download">{{ __('Export') }}</x-admin.dropdown.item>
                        <x-admin.dropdown.separator />
                        <x-admin.dropdown.item icon="trash" variant="danger">{{ __('Delete') }}</x-admin.dropdown.item>
                    </x-admin.dropdown>
                </div>

                <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-5">
                    <span class="mr-1 text-sm text-stone-500">{{ __('Toasts:') }}</span>
                    @foreach (['success' => __('Saved'), 'info' => __('Heads up'), 'warning' => __('Careful'), 'danger' => __('Failed')] as $variant => $label)
                        <x-admin.button wire:key="toast-{{ $variant }}" variant="soft" size="sm" x-on:click="$dispatch('toast', { message: @js($label.' — '.__('this is a :variant toast.', ['variant' => $variant])), variant: @js($variant) })">{{ $label }}</x-admin.button>
                    @endforeach
                </div>
            </x-admin.card>

            <x-admin.card :title="__('Segmented control & tabs')" description="x-admin.segmented · bind with wire:model or x-model">
                <div class="flex flex-col gap-4">
                    <x-admin.segmented wire:model.live="demoView" :options="['day' => __('Day'), 'week' => __('Week'), 'month' => __('Month')]" />
                    <p class="text-sm text-stone-500">{{ __('Selected:') }} <span class="font-medium text-stone-900">{{ $demoView }}</span></p>
                </div>
            </x-admin.card>

            <x-admin.card :title="__('Breadcrumbs')">
                <x-admin.breadcrumbs :items="['Dashboard' => route('admin.dashboard'), 'Orders' => route('admin.orders'), 'Order #128' => null]" />
            </x-admin.card>
        </div>
    </div>

    {{-- Data display --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <x-admin.card :title="__('Gauge')" description="x-admin.gauge">
            <x-admin.gauge :value="72" :caption="__('of monthly target')" class="mt-4" />
        </x-admin.card>

        <x-admin.card :title="__('Bar list & progress')" description="x-admin.bar-list · x-admin.progress">
            <x-admin.bar-list :items="[
                ['label' => 'Mermaid gowns', 'value' => 42],
                ['label' => 'Ball gowns', 'value' => 31],
                ['label' => 'Suits', 'value' => 18],
                ['label' => 'Veils', 'value' => 9],
            ]" />
        </x-admin.card>

        <x-admin.card :title="__('Donut chart')" description="x-admin.donut-chart">
            <x-admin.donut-chart
                :label="__('Pieces')"
                :segments="[
                    ['label' => 'In store', 'value' => 64],
                    ['label' => 'Rented out', 'value' => 28],
                    ['label' => 'At tailor', 'value' => 9],
                    ['label' => 'Cleaning', 'value' => 6],
                ]"
            />
        </x-admin.card>
    </div>

    <x-admin.card :title="__('Line chart')" description="x-admin.line-chart · labels, series, currency">
        <x-admin.line-chart
            :labels="['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun']"
            :series="[
                ['name' => __('This week'), 'values' => [1200, 1900, 1500, 2600, 2200, 3900, 3100]],
                ['name' => __('Last week'), 'values' => [900, 1400, 1700, 1600, 2400, 2800, 2300], 'dashed' => true],
            ]"
            :currency="config('app.currency')"
        />
    </x-admin.card>

    {{-- Table --}}
    <x-admin.card :title="__('Table')" description="x-admin.table · table.heading · table.row · table.cell" :padding="false">
        <div class="mt-4">
            <x-admin.table>
                <x-slot:head>
                    <x-admin.table.heading sortable direction="asc">{{ __('Name') }}</x-admin.table.heading>
                    <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                    <x-admin.table.heading sortable>{{ __('Date') }}</x-admin.table.heading>
                    <x-admin.table.heading align="right">{{ __('Amount') }}</x-admin.table.heading>
                </x-slot:head>

                @foreach ([['Amara Okafor', 'success', 'Paid', '12 Dec 2026', 450], ['Sophie Laurent', 'warning', 'Pending', '14 Dec 2026', 1200], ['Grace Achieng', 'danger', 'Overdue', '02 Dec 2026', 300]] as [$name, $variant, $status, $date, $amount])
                    <x-admin.table.row wire:key="demo-row-{{ $loop->index }}">
                        <x-admin.table.cell>
                            <div class="flex items-center gap-2.5"><x-admin.avatar :name="$name" size="xs" /><span class="font-medium text-stone-900">{{ $name }}</span></div>
                        </x-admin.table.cell>
                        <x-admin.table.cell><x-admin.badge :variant="$variant" dot>{{ $status }}</x-admin.badge></x-admin.table.cell>
                        <x-admin.table.cell>{{ $date }}</x-admin.table.cell>
                        <x-admin.table.cell align="right" class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($amount) }}</x-admin.table.cell>
                    </x-admin.table.row>
                @endforeach
            </x-admin.table>
        </div>
    </x-admin.card>

    <x-admin.card :title="__('Empty state')" description="x-admin.empty-state">
        <x-admin.empty-state icon="inbox" :title="__('No messages yet')" :description="__('When customers reach out, their messages will land here.')">
            <x-admin.button icon="plus" size="sm">{{ __('Compose') }}</x-admin.button>
        </x-admin.empty-state>
    </x-admin.card>

    <x-admin.modal name="ui-kit-modal" :title="__('Confirm fitting')" :description="__('Modals trap focus, close on escape and lock page scroll.')">
        <p class="text-sm text-stone-600">{{ __('Book a second fitting for Saturday at 10:00?') }}</p>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button x-on:click="open = false; $dispatch('toast', { message: @js(__('Fitting booked.')), variant: 'success' })">{{ __('Book fitting') }}</x-admin.button>
        </x-slot:footer>
    </x-admin.modal>

    <x-admin.drawer name="ui-kit-drawer" :title="__('Drawer')" :description="__('Great for record details without leaving the list.')">
        <div class="flex flex-col gap-4 text-sm text-stone-600">
            <x-admin.alert variant="brand">{{ __('Drawers share the open-modal / close-modal events with modals.') }}</x-admin.alert>
            <p>{{ __('Put detail views, filters or quick-edit forms in here.') }}</p>
        </div>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Close') }}</x-admin.button>
        </x-slot:footer>
    </x-admin.drawer>
</div>
