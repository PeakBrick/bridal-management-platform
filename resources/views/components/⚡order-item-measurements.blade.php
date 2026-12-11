<?php

use App\Enums\MeasurementInputType;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplateField;
use App\Models\OrderItem;
use App\Services\MeasurementService;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The expandable measurements area of an order item on the order page.
 * Lists the item's sets; taking and editing happen in the measurement set form panel.
 */
new class extends Component {
    public OrderItem $orderItem;

    /**
     * @return Collection<int, MeasurementSet>
     */
    #[Computed]
    public function measurementSets(): Collection
    {
        return $this->orderItem->measurementSets()
            ->with(['values', 'template.templateFields.field'])
            ->latest('taken_at')
            ->latest('id')
            ->get();
    }

    #[Computed]
    public function canTakeMore(): bool
    {
        return app(MeasurementService::class)->canCapture($this->orderItem);
    }

    /**
     * A one-line summary of each set's recorded values, e.g. "Bust 88 cm · Waist 70 cm", keyed by set id.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function summaries(): array
    {
        return $this->measurementSets
            ->mapWithKeys(fn (MeasurementSet $measurementSet): array => [$measurementSet->id => $this->summarise($measurementSet)])
            ->all();
    }

    public function create(MeasurementService $measurementService): void
    {
        if ($blockedReason = $measurementService->newSetBlockedReason($this->orderItem)) {
            $this->dispatch('toast', message: $blockedReason, variant: 'danger');

            return;
        }

        $this->dispatch('open-measurement-form', orderItemId: $this->orderItem->id);
    }

    public function edit(int $setId): void
    {
        $measurementSet = $this->findSet($setId);

        $this->dispatch('open-measurement-form', orderItemId: $this->orderItem->id, setId: $measurementSet->id);
    }

    public function delete(int $setId, MeasurementService $measurementService): void
    {
        $measurementService->delete($this->findSet($setId));

        $this->dispatch('measurements-updated');
        $this->dispatch('toast', message: __('Measurements deleted.'), variant: 'success');
    }

    /**
     * Reloads the item's sets whenever measurements are saved or deleted on the page.
     */
    #[On('measurements-updated')]
    public function refreshSets(): void
    {
        unset($this->measurementSets, $this->summaries, $this->canTakeMore);
    }

    private function summarise(MeasurementSet $measurementSet): string
    {
        $recorded = $measurementSet->values->keyBy('measurement_template_field_id');

        return $measurementSet->template->templateFields
            ->filter(fn (MeasurementTemplateField $templateField): bool => $recorded->has($templateField->id))
            ->map(function (MeasurementTemplateField $templateField) use ($recorded): string {
                $measurementValue = $recorded[$templateField->id];
                $label = $templateField->label ?? $templateField->field->name;

                return $templateField->field->input_type === MeasurementInputType::Boolean
                    ? $label.': '.($measurementValue->value === '1' ? __('Yes') : __('No'))
                    : trim($label.' '.$measurementValue->value.' '.$measurementValue->unit?->value);
            })
            ->implode(' · ');
    }

    private function findSet(int $setId): MeasurementSet
    {
        return $this->orderItem->measurementSets()->findOrFail($setId);
    }
};
?>

<div class="flex flex-col gap-3">
    @if ($this->measurementSets->isEmpty())
        <p class="text-sm text-stone-500">{{ __('No measurements taken yet.') }}</p>
    @else
        <ul class="divide-y divide-stone-100 rounded-xl bg-white ring-1 ring-stone-200/70">
            @foreach ($this->measurementSets as $measurementSet)
                <li wire:key="measurement-set-{{ $measurementSet->id }}" class="flex items-start gap-3 px-3 py-2.5">
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-stone-800">
                            {{ $measurementSet->measured_for ?? __('Measurements') }}
                            <span class="font-normal text-stone-400">· {{ ($measurementSet->taken_at ?? $measurementSet->created_at)->format('j M Y') }}</span>
                        </p>
                        <p class="mt-0.5 text-xs text-stone-500 tabular-nums">{{ $this->summaries[$measurementSet->id] ?: __('No values recorded.') }}</p>
                    </div>
                    <div class="flex shrink-0 gap-1">
                        <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $measurementSet->id }})" :aria-label="__('Edit measurements')" />
                        <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $measurementSet->id }})" wire:confirm="{{ __('Delete these measurements?') }}" :aria-label="__('Delete measurements')" />
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($this->canTakeMore)
        <x-admin.button variant="soft" size="sm" icon="plus" wire:click="create" class="self-start">{{ __('Take measurements') }}</x-admin.button>
    @endif
</div>
