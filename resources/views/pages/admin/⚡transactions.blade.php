<?php

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Transactions')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $method = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public ?int $editingTransactionId = null;

    public string $transactionType = 'income';

    public string $amount = '';

    public string $paymentMethod = 'cash';

    public string $status = 'completed';

    public string $transactionDate = '';

    public string $notes = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['type', 'method', 'from', 'to'], true)) {
            $this->resetPage();
            unset($this->summary);
        }
    }

    /**
     * @return LengthAwarePaginator<int, Transaction>
     */
    #[Computed]
    public function transactions(): LengthAwarePaginator
    {
        return $this->filteredQuery()
            ->with('user')
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(15);
    }

    /**
     * Completed totals for the current filters.
     *
     * @return array{income: float, expenses: float, net: float, pending: int}
     */
    #[Computed]
    public function summary(): array
    {
        $totals = $this->filteredQuery()
            ->where('status', TransactionStatus::Completed)
            ->selectRaw('type, sum(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (float) ($totals[TransactionType::Income->value] ?? 0);
        $expenses = (float) ($totals[TransactionType::Expense->value] ?? 0);

        return [
            'income' => $income,
            'expenses' => $expenses,
            'net' => $income - $expenses,
            'pending' => $this->filteredQuery()->where('status', TransactionStatus::Pending)->count(),
        ];
    }

    public function clearFilters(): void
    {
        $this->reset('type', 'method', 'from', 'to');
        $this->resetPage();
        unset($this->summary);
    }

    public function create(string $type = 'income'): void
    {
        $this->resetForm();
        $this->transactionType = TransactionType::tryFrom($type)?->value ?? TransactionType::Income->value;

        $this->dispatch('open-modal', name: 'transaction-form');
    }

    public function edit(int $transactionId): void
    {
        $transaction = Transaction::query()->findOrFail($transactionId);

        $this->resetValidation();
        $this->editingTransactionId = $transaction->id;
        $this->transactionType = $transaction->type->value;
        $this->amount = (string) $transaction->amount;
        $this->paymentMethod = $transaction->payment_method->value;
        $this->status = $transaction->status->value;
        $this->transactionDate = $transaction->transaction_date->toDateString();
        $this->notes = $transaction->notes ?? '';

        $this->dispatch('open-modal', name: 'transaction-form');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'transactionType' => ['required', Rule::enum(TransactionType::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
            'paymentMethod' => ['required', Rule::enum(PaymentMethod::class)],
            'status' => ['required', Rule::enum(TransactionStatus::class)],
            'transactionDate' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], attributes: [
            'transactionType' => __('type'),
            'paymentMethod' => __('payment method'),
            'transactionDate' => __('date'),
        ]);

        $attributes = [
            'type' => $validated['transactionType'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['paymentMethod'],
            'status' => $validated['status'],
            'transaction_date' => $validated['transactionDate'],
            'notes' => $validated['notes'] ?: null,
        ];

        if ($this->editingTransactionId) {
            Transaction::query()->findOrFail($this->editingTransactionId)->update($attributes);
        } else {
            Transaction::query()->create($attributes + ['user_id' => auth()->id()]);
        }

        $message = $this->editingTransactionId ? __('Transaction updated.') : __('Transaction recorded.');

        $this->resetForm();
        unset($this->summary);
        $this->dispatch('close-modal', name: 'transaction-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $transactionId): void
    {
        Transaction::query()->findOrFail($transactionId)->delete();

        unset($this->summary);
        $this->dispatch('toast', message: __('Transaction deleted.'), variant: 'success');
    }

    /**
     * @return Builder<Transaction>
     */
    private function filteredQuery(): Builder
    {
        return Transaction::query()
            ->when(TransactionType::tryFrom($this->type), fn ($query, TransactionType $type) => $query->where('type', $type))
            ->when(PaymentMethod::tryFrom($this->method), fn ($query, PaymentMethod $method) => $query->where('payment_method', $method))
            ->when($this->isDate($this->from), fn ($query) => $query->whereDate('transaction_date', '>=', $this->from))
            ->when($this->isDate($this->to), fn ($query) => $query->whereDate('transaction_date', '<=', $this->to));
    }

    private function isDate(string $value): bool
    {
        return $value !== '' && strtotime($value) !== false;
    }

    private function resetForm(): void
    {
        $this->reset('editingTransactionId', 'transactionType', 'amount', 'paymentMethod', 'status', 'notes');
        $this->transactionDate = today()->toDateString();
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Transactions')" :description="__('Money in and out of the business.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Transactions') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="trending-down" wire:click="create('expense')">{{ __('Record expense') }}</x-admin.button>
        <x-admin.button icon="plus" wire:click="create('income')">{{ __('Record income') }}</x-admin.button>
    </x-admin.page-header>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-admin.stat-card highlight :label="__('Income')" :value="Number::currency($this->summary['income'], precision: 0)" icon="trending-up" />
        <x-admin.stat-card :label="__('Expenses')" :value="Number::currency($this->summary['expenses'], precision: 0)" icon="trending-down" />
        <x-admin.stat-card :label="__('Net')" :value="Number::currency($this->summary['net'], precision: 0)" icon="wallet">
            @if ($this->summary['pending'] > 0)
                <x-admin.badge variant="warning" dot class="absolute right-5 bottom-5">{{ __(':count pending', ['count' => $this->summary['pending']]) }}</x-admin.badge>
            @endif
        </x-admin.stat-card>
    </div>

    <x-admin.card :padding="false">
        <div class="flex flex-col gap-3 p-5 xl:flex-row xl:items-center">
            <x-admin.segmented wire:model.live="type" :options="['' => __('All')] + \App\Enums\TransactionType::options()" />

            <div class="grid flex-1 gap-3 sm:grid-cols-3 xl:ml-auto xl:max-w-2xl">
                <x-admin.select wire:model.live="method" :options="\App\Enums\PaymentMethod::options()" :placeholder="__('All methods')" :aria-label="__('Filter by payment method')" />
                <x-admin.input type="date" wire:model.live="from" :aria-label="__('From date')" />
                <x-admin.input type="date" wire:model.live="to" :aria-label="__('To date')" />
            </div>

            @if ($type || $method || $from || $to)
                <x-admin.button variant="ghost" size="sm" icon="x" wire:click="clearFilters">{{ __('Clear') }}</x-admin.button>
            @endif
        </div>

        <div wire:loading.class="opacity-60" wire:target="type, method, from, to, clearFilters, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->transactions->isEmpty())
                <x-admin.empty-state icon="wallet" :title="__('No transactions')" :description="__('Nothing matches these filters yet.')" />
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading>{{ __('Date') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Details') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Method') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Recorded by') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                        <x-admin.table.heading align="right">{{ __('Amount') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->transactions as $transaction)
                        @php($isIncome = $transaction->type === \App\Enums\TransactionType::Income)
                        <x-admin.table.row wire:key="transaction-{{ $transaction->id }}">
                            <x-admin.table.cell class="text-stone-800">{{ $transaction->transaction_date->format('j M Y') }}</x-admin.table.cell>
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <span @class(['grid size-8 shrink-0 place-items-center rounded-lg', 'bg-emerald-50 text-emerald-600' => $isIncome, 'bg-rose-50 text-rose-600' => ! $isIncome])>
                                        <x-admin.icon :name="$isIncome ? 'arrow-down-right' : 'arrow-up-right'" class="size-4" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="font-medium text-stone-900">{{ $transaction->type->label() }}</p>
                                        <p class="max-w-64 truncate text-xs text-stone-500">{{ $transaction->notes ?? '—' }}</p>
                                    </div>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>{{ $transaction->payment_method->label() }}</x-admin.table.cell>
                            <x-admin.table.cell>{{ $transaction->user->full_name }}</x-admin.table.cell>
                            <x-admin.table.cell><x-admin.badge :variant="$transaction->status->color()" dot>{{ $transaction->status->label() }}</x-admin.badge></x-admin.table.cell>
                            <x-admin.table.cell align="right" @class(['font-semibold tabular-nums', 'text-emerald-600' => $isIncome, 'text-stone-900' => ! $isIncome])>
                                {{ $isIncome ? '+' : '−' }}{{ Number::currency($transaction->amount) }}
                            </x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $transaction->id }})" :aria-label="__('Edit transaction')" />
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $transaction->id }})" wire:confirm="{{ __('Delete this transaction?') }}" :aria-label="__('Delete transaction')" />
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->transactions->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="transaction-form" :title="$editingTransactionId ? __('Edit transaction') : __('Record transaction')">
        <form wire:submit="save" id="transaction-form" class="grid gap-4 sm:grid-cols-2">
            <x-admin.field :label="__('Type')" name="transactionType" required class="sm:col-span-2">
                <x-admin.segmented wire:model="transactionType" name="transaction-type" :options="\App\Enums\TransactionType::options()" class="w-full *:flex-1 *:text-center" />
            </x-admin.field>

            <x-admin.field :label="__('Amount')" for="transaction-amount" name="amount" required>
                <x-admin.input id="transaction-amount" type="number" step="0.01" min="0" wire:model="amount" :prefix="config('app.currency')" />
            </x-admin.field>

            <x-admin.field :label="__('Date')" for="transaction-date" name="transactionDate" required>
                <x-admin.input id="transaction-date" type="date" wire:model="transactionDate" />
            </x-admin.field>

            <x-admin.field :label="__('Payment method')" for="transaction-method" name="paymentMethod" required>
                <x-admin.select id="transaction-method" wire:model="paymentMethod" :options="\App\Enums\PaymentMethod::options()" />
            </x-admin.field>

            <x-admin.field :label="__('Status')" for="transaction-status" name="status" required>
                <x-admin.select id="transaction-status" wire:model="status" :options="\App\Enums\TransactionStatus::options()" />
            </x-admin.field>

            <x-admin.field :label="__('Notes')" for="transaction-notes" name="notes" class="sm:col-span-2">
                <x-admin.textarea id="transaction-notes" wire:model="notes" rows="3" :placeholder="__('What was this for?')" />
            </x-admin.field>
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="transaction-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingTransactionId ? __('Save changes') : __('Record transaction') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
