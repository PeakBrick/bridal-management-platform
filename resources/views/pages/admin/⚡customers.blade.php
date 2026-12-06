<?php

use App\Enums\CustomerType;
use App\Models\Country;
use App\Models\Customer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Customers')]
class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    public ?int $editingCustomerId = null;

    public string $name = '';

    public string $customerType = 'individual';

    public string $email = '';

    public string $phoneCountryId = '';

    public string $phone = '';

    public string $about = '';

    public function mount(): void
    {
        $this->phoneCountryId = $this->defaultPhoneCountryId();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Customer>
     */
    #[Computed]
    public function customers(): LengthAwarePaginator
    {
        return Customer::query()
            ->with([
                'emails' => fn($query) => $query->orderByDesc('is_primary'),
                'phones' => fn($query) => $query->with('country')->orderByDesc('is_primary'),
            ])
            ->when(CustomerType::tryFrom($this->type), fn($query, CustomerType $type) => $query->where('type', $type))
            ->when($this->search !== '', fn($query) => $query->where(fn($query) => $query
                ->where('name', 'like', "%{$this->search}%")
                ->orWhereRelation('emails', 'email_address', 'like', "%{$this->search}%")
                ->orWhereRelation('phones', 'phone', 'like', "%{$this->search}%")))
            ->latest()
            ->latest('id')
            ->paginate(12);
    }

    /**
     * Dial code options keyed by country id, e.g. "Uganda (+256)".
     *
     * @return Collection<int, string>
     */
    #[Computed(persist: true)]
    public function phoneCountries(): Collection
    {
        return Country::query()
            ->orderBy('name')
            ->get(['id', 'name', 'dial_code'])
            ->mapWithKeys(fn(Country $country): array => [$country->id => "{$country->name} ({$country->dial_code})"]);
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'customer-form');
    }

    public function edit(int $customerId): void
    {
        $customer = Customer::query()->with(['emails', 'phones'])->findOrFail($customerId);

        $this->resetValidation();
        $this->editingCustomerId = $customer->id;
        $this->name = $customer->name;
        $this->customerType = $customer->type->value;
        $this->email = $customer->emails->sortByDesc('is_primary')->first()?->email_address ?? '';
        $primaryPhone = $customer->phones->sortByDesc('is_primary')->first();
        $this->phoneCountryId = $primaryPhone ? (string)$primaryPhone->country_id : $this->defaultPhoneCountryId();
        $this->phone = $primaryPhone?->phone ?? '';
        $this->about = $customer->about ?? '';

        $this->dispatch('open-modal', name: 'customer-form');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'customerType' => ['required', Rule::enum(CustomerType::class)],
            'email' => ['nullable', 'email', 'max:255'],
            'phoneCountryId' => ['required_with:phone', 'nullable', Rule::exists('countries', 'id')],
            'phone' => ['nullable', 'string', 'max:30'],
            'about' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['customerType' => __('type'), 'phoneCountryId' => __('country code')]);

        DB::transaction(function () use ($validated): void {
            $customer = Customer::query()->updateOrCreate(['id' => $this->editingCustomerId], [
                'name' => $validated['name'],
                'type' => $validated['customerType'],
                'about' => $validated['about'] ?: null,
            ]);

            $this->syncPrimary($customer->emails(), 'email_address', $validated['email']);
            $this->syncPrimary($customer->phones(), 'phone', $validated['phone'], ['country_id' => $validated['phoneCountryId']]);
        });

        $message = $this->editingCustomerId ? __('Customer updated.') : __('Customer added.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'customer-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $customerId): void
    {
        DB::transaction(function () use ($customerId): void {
            $customer = Customer::query()->findOrFail($customerId);

            $customer->emails()->delete();
            $customer->phones()->delete();
            $customer->addresses()->delete();
            $customer->delete();
        });

        $this->dispatch('toast', message: __('Customer deleted.'), variant: 'success');
    }

    /**
     * Create, update or remove the primary contact record of a polymorphic relation.
     *
     * @param MorphMany<Model, Customer> $relation
     * @param array<string, mixed> $extraAttributes
     */
    private function syncPrimary(MorphMany $relation, string $column, ?string $value, array $extraAttributes = []): void
    {
        $primary = $relation->orderByDesc('is_primary')->first();

        if (blank($value)) {
            $primary?->delete();

            return;
        }

        if ($primary) {
            $primary->update([$column => $value, 'is_primary' => true, ...$extraAttributes]);

            return;
        }

        $relation->create([$column => $value, 'is_primary' => true, ...$extraAttributes]);
    }

    private function resetForm(): void
    {
        $this->reset('editingCustomerId', 'name', 'customerType', 'email', 'phone', 'about');
        $this->phoneCountryId = $this->defaultPhoneCountryId();
        $this->resetValidation();
    }

    private function defaultPhoneCountryId(): string
    {
        return (string)Country::query()->where('name', config('app.default_country'))->value('id');
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Customers')"
                         :description="__('Brides, grooms and the planners who send them your way.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Customers') => null]"/>
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('Add customer') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
            <x-admin.segmented wire:model.live="type"
                               :options="['' => __('All')] + CustomerType::options()"/>

            <div class="w-full sm:max-w-xs">
                <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search"
                               :placeholder="__('Name, email or phone…')" :aria-label="__('Search customers')"/>
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, type, gotoPage, nextPage, previousPage"
             class="transition-opacity">
            @if ($this->customers->isEmpty())
                <x-admin.empty-state icon="users" :title="__('No customers found')"
                                     :description="__('Add a customer or try a different search.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add customer') }}</x-admin.button>
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading>{{ __('Customer') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Contact') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Type') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Added') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->customers as $customer)
                        <x-admin.table.row wire:key="customer-{{ $customer->id }}">
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <x-admin.avatar :name="$customer->name"/>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-stone-900">{{ $customer->name }}</p>
                                        @if ($customer->about)
                                            <p class="max-w-xs truncate text-xs text-stone-500">{{ $customer->about }}</p>
                                        @endif
                                    </div>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                <p class="text-stone-800">{{ $customer->emails->first()?->email_address ?? '—' }}</p>
                                @if ($primaryPhone = $customer->phones->first())
                                    <p class="text-xs text-stone-500">{{ $primaryPhone->country->dial_code }} {{ $primaryPhone->phone }}</p>
                                @endif
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                <x-admin.badge
                                    :variant="$customer->type === CustomerType::ServiceProvider ? 'info' : 'brand'">{{ $customer->type->label() }}</x-admin.badge>
                            </x-admin.table.cell>
                            <x-admin.table.cell>{{ $customer->created_at->format('j M Y') }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil"
                                                    wire:click="edit({{ $customer->id }})"
                                                    :aria-label="__('Edit :name', ['name' => $customer->name])"/>
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash"
                                                    wire:click="delete({{ $customer->id }})"
                                                    wire:confirm="{{ __('Delete :name and their contact details?', ['name' => $customer->name]) }}"
                                                    :aria-label="__('Delete :name', ['name' => $customer->name])"/>
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->customers->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="customer-form" :title="$editingCustomerId ? __('Edit customer') : __('Add customer')">
        <form wire:submit="save" id="customer-form" class="grid gap-4 sm:grid-cols-2">
            <x-admin.field :label="__('Name')" for="customer-name" name="name" required>
                <x-admin.input id="customer-name" wire:model="name"/>
            </x-admin.field>

            <x-admin.field :label="__('Type')" for="customer-type" name="customerType" required>
                <x-admin.select id="customer-type" wire:model="customerType"
                                :options="CustomerType::options()"/>
            </x-admin.field>

            <x-admin.field :label="__('Email')" for="customer-email" name="email" class="sm:col-span-2">
                <x-admin.input id="customer-email" type="email" wire:model="email" icon="mail"/>
            </x-admin.field>

            <x-admin.field :label="__('Phone')" for="customer-phone" name="phone" class="sm:col-span-2"
                           :hint="__('Pick the country, then enter the number without its country code.')">
                <div class="flex gap-2">
                    <div class="w-44 shrink-0 sm:w-52">
                        <x-admin.select wire:model="phoneCountryId" :options="$this->phoneCountries"
                                        :placeholder="__('Country')" :aria-label="__('Country code')"/>
                    </div>
                    <div class="min-w-0 flex-1">
                        <x-admin.input id="customer-phone" type="tel" wire:model="phone" icon="phone"
                                       :placeholder="__('e.g. 700 123456')"/>
                    </div>
                </div>
                @error('phoneCountryId')
                <p class="flex items-center gap-1 text-xs font-medium text-rose-600">
                    <x-admin.icon name="alert-triangle" class="size-3.5"/>
                    {{ $message }}
                </p>
                @enderror
            </x-admin.field>

            <x-admin.field :label="__('Notes')" for="customer-about" name="about" class="sm:col-span-2"
                           :hint="__('Wedding date, style preferences, anything worth remembering.')">
                <x-admin.textarea id="customer-about" wire:model="about" rows="3"/>
            </x-admin.field>
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="customer-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4"/>
                {{ $editingCustomerId ? __('Save changes') : __('Add customer') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
