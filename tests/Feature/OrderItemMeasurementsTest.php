<?php

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementUnit;
use App\Models\Customer;
use App\Models\MeasurementField;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\MeasurementValue;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\MeasurementService;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * An order item whose product category uses the given template.
 */
function orderItemUsingTemplate(MeasurementTemplate $template): OrderItem
{
    $category = ProductCategory::factory()->create(['measurement_template_id' => $template->id]);

    return OrderItem::factory()->for(Product::factory()->for($category, 'category'))->create();
}

function addTemplateField(MeasurementTemplate $template, array $fieldAttributes = [], array $templateFieldAttributes = []): MeasurementTemplateField
{
    return MeasurementTemplateField::factory()
        ->for($template, 'template')
        ->for(MeasurementField::factory()->state($fieldAttributes), 'field')
        ->create(['is_required' => false, ...$templateFieldAttributes]);
}

test('only order items whose category has a template can be expanded to show measurements', function () {
    $measurableItem = orderItemUsingTemplate(MeasurementTemplate::factory()->create());
    $unmeasurableItem = OrderItem::factory()->for($measurableItem->order)->create();

    Livewire::test('pages::admin.order', ['order' => $measurableItem->order])
        ->assertSeeLivewire('order-item-measurements')
        ->assertSeeLivewire('measurement-set-form')
        ->assertSeeHtml("order-item-measurements-{$measurableItem->id}")
        ->assertDontSeeHtml("order-item-measurements-{$unmeasurableItem->id}");
});

test('taking or editing measurements opens the form panel for the item', function () {
    $template = MeasurementTemplate::factory()->create();
    $orderItem = orderItemUsingTemplate($template);
    $orderItem->update(['quantity' => 2]);
    $measurementSet = MeasurementSet::factory()->for($orderItem)->for($template, 'template')->create();

    Livewire::test('order-item-measurements', ['orderItem' => $orderItem])
        ->call('create')
        ->assertDispatched('open-measurement-form', orderItemId: $orderItem->id)
        ->call('edit', $measurementSet->id)
        ->assertDispatched('open-measurement-form', orderItemId: $orderItem->id, setId: $measurementSet->id);
});

test('the form panel shows the order item being measured', function () {
    $template = MeasurementTemplate::factory()->create();
    $orderItem = orderItemUsingTemplate($template);
    $orderItem->update(['quantity' => 3]);
    MeasurementSet::factory()->for($orderItem)->for($template, 'template')->create();
    $product = $orderItem->product;

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id)
        ->assertDispatched('open-modal', name: 'measurement-set-form')
        ->assertSee($product->name)
        ->assertSee($product->category->name)
        ->assertSee('Product #'.$product->id)
        ->assertSee('1 of 3 measured');
});

test('measurements are saved against the category template', function () {
    $template = MeasurementTemplate::factory()->create(['version' => 3]);
    $bust = addTemplateField($template, ['default_unit' => MeasurementUnit::Centimeter], ['unit' => MeasurementUnit::Inch, 'is_required' => true]);
    $neckline = addTemplateField($template, ['input_type' => MeasurementInputType::Select, 'options' => ['V-neck', 'Halter'], 'default_unit' => null]);
    $hips = addTemplateField($template, ['default_unit' => MeasurementUnit::Centimeter]);
    $orderItem = orderItemUsingTemplate($template);
    $orderItem->order->customer()->associate(Customer::factory()->create())->save();

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id)
        ->assertSet('measuredFor', '')
        ->set('measuredFor', 'Bride')
        ->set("values.{$bust->id}", '36.5')
        ->set("values.{$neckline->id}", 'Halter')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('orderItemId', null)
        ->assertDispatched('close-modal', name: 'measurement-set-form')
        ->assertDispatched('measurements-updated');

    $measurementSet = MeasurementSet::query()->with('values')->sole();
    $values = $measurementSet->values->keyBy('measurement_template_field_id');

    expect($measurementSet)
        ->order_item_id->toBe($orderItem->id)
        ->measurement_template_id->toBe($template->id)
        ->measurement_template_version->toBe(3)
        ->measured_for->toBe('Bride')
        ->and($values[$bust->id]->value)->toBe('36.5')
        ->and($values[$bust->id]->unit)->toBe(MeasurementUnit::Inch)
        ->and($values[$neckline->id]->value)->toBe('Halter')
        ->and($values[$neckline->id]->unit)->toBeNull()
        ->and($values->has($hips->id))->toBeFalse();
});

test('measurement values are validated against their field', function (array $fieldAttributes, array $templateFieldAttributes, mixed $value, string $rule) {
    $template = MeasurementTemplate::factory()->create();
    $templateField = addTemplateField($template, $fieldAttributes, $templateFieldAttributes);
    $orderItem = orderItemUsingTemplate($template);

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id)
        ->set("values.{$templateField->id}", $value)
        ->call('save')
        ->assertHasErrors(["values.{$templateField->id}" => $rule]);

    expect(MeasurementSet::query()->count())->toBe(0);
})->with([
    'missing required value' => [[], ['is_required' => true], '', 'required'],
    'non-numeric number' => [[], [], 'thirty', 'numeric'],
    'negative number' => [[], [], '-4', 'min'],
    'option not on the list' => [['input_type' => MeasurementInputType::Select, 'options' => ['V-neck']], [], 'Strapless', 'in'],
]);

test('measurements cannot be taken when the category has no active template', function (?MeasurementTemplate $template) {
    $category = ProductCategory::factory()->create(['measurement_template_id' => $template?->id]);
    $orderItem = OrderItem::factory()->for(Product::factory()->for($category, 'category'))->create();

    Livewire::test('order-item-measurements', ['orderItem' => $orderItem])
        ->assertDontSeeHtml('wire:click="create"')
        ->call('create')
        ->assertDispatched('toast', variant: 'danger')
        ->assertNotDispatched('open-measurement-form');

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id)
        ->assertDispatched('toast', variant: 'danger')
        ->assertNotDispatched('open-modal')
        ->assertSet('orderItemId', null)
        ->call('save');

    expect(MeasurementSet::query()->count())->toBe(0);
})->with([
    'no template' => fn () => null,
    'inactive template' => fn () => MeasurementTemplate::factory()->inactive()->create(),
]);

test('no more measurement sets can be taken than the item quantity', function () {
    $template = MeasurementTemplate::factory()->create();
    $orderItem = orderItemUsingTemplate($template);
    $orderItem->update(['quantity' => 2]);
    $measurementSets = MeasurementSet::factory()->count(2)->for($orderItem)->for($template, 'template')->create();

    Livewire::test('order-item-measurements', ['orderItem' => $orderItem])
        ->assertDontSeeHtml('wire:click="create"')
        ->call('create')
        ->assertDispatched('toast', message: 'This item has a quantity of 2, so only 2 measurement sets can be taken.', variant: 'danger');

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id)
        ->assertDispatched('toast', variant: 'danger')
        ->assertSet('orderItemId', null)
        ->call('open', $orderItem->id, $measurementSets->first()->id)
        ->set('measuredFor', 'Bridesmaid')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast', variant: 'success');

    expect($orderItem->measurementSets()->count())->toBe(2)
        ->and($measurementSets->first()->fresh()->measured_for)->toBe('Bridesmaid');
});

test('the service refuses a new measurement set once the item quantity is reached', function () {
    $template = MeasurementTemplate::factory()->create();
    $orderItem = orderItemUsingTemplate($template);
    MeasurementSet::factory()->for($orderItem)->for($template, 'template')->create();

    app(MeasurementService::class)->save($orderItem, null, ['measured_for' => null, 'taken_at' => now(), 'notes' => null], []);
})->throws(DomainException::class);

test('editing keeps the set on its original template and clearing a value removes it', function () {
    $originalTemplate = MeasurementTemplate::factory()->create();
    $waist = addTemplateField($originalTemplate);
    $hips = addTemplateField($originalTemplate);
    $orderItem = orderItemUsingTemplate($originalTemplate);
    $measurementSet = MeasurementSet::factory()->for($orderItem)->for($originalTemplate, 'template')->create();
    MeasurementValue::factory()->for($measurementSet)->for($waist, 'templateField')->create(['value' => '70']);
    MeasurementValue::factory()->for($measurementSet)->for($hips, 'templateField')->create(['value' => '95']);

    $orderItem->product->category->update(['measurement_template_id' => MeasurementTemplate::factory()->create()->id]);

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id, $measurementSet->id)
        ->assertSet("values.{$waist->id}", '70')
        ->set("values.{$waist->id}", '72')
        ->set("values.{$hips->id}", '')
        ->call('save')
        ->assertHasNoErrors();

    expect($measurementSet->fresh()->measurement_template_id)->toBe($originalTemplate->id)
        ->and($measurementSet->values()->pluck('value', 'measurement_template_field_id')->all())->toBe([$waist->id => '72']);
});

test('a measurement set can be deleted with its values', function () {
    $measurementValue = MeasurementValue::factory()->create();
    $measurementSet = $measurementValue->measurementSet;

    Livewire::test('order-item-measurements', ['orderItem' => $measurementSet->orderItem])
        ->call('delete', $measurementSet->id)
        ->assertDispatched('measurements-updated')
        ->assertDispatched('toast', variant: 'success');

    $this->assertModelMissing($measurementSet);
    $this->assertModelMissing($measurementValue);
});

test('measurement sets and items of another order cannot be opened or changed', function () {
    $orderItem = orderItemUsingTemplate(MeasurementTemplate::factory()->create());
    $otherSet = MeasurementSet::factory()->create();

    Livewire::test('order-item-measurements', ['orderItem' => $orderItem])
        ->call('delete', $otherSet->id)
        ->assertNotFound();

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $orderItem->id, $otherSet->id)
        ->assertNotFound();

    Livewire::test('measurement-set-form', ['order' => $orderItem->order])
        ->call('open', $otherSet->order_item_id)
        ->assertNotFound();

    $this->assertModelExists($otherSet);
});

test('recorded values are summarised under their item', function () {
    $template = MeasurementTemplate::factory()->create();
    $bust = addTemplateField($template, ['name' => 'Full bust']);
    $orderItem = orderItemUsingTemplate($template);
    $measurementSet = MeasurementSet::factory()->for($orderItem)->for($template, 'template')->create(['measured_for' => 'Maid of honour']);
    MeasurementValue::factory()->for($measurementSet)->for($bust, 'templateField')->create(['value' => '88.5', 'unit' => MeasurementUnit::Centimeter]);

    Livewire::test('order-item-measurements', ['orderItem' => $orderItem])
        ->assertSeeInOrder(['Maid of honour', 'Full bust 88.5 cm']);
});
