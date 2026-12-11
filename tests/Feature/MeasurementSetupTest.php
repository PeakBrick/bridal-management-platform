<?php

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\MeasurementValue;
use App\Models\ProductCategory;
use App\Models\User;
use App\Services\MeasurementTemplateService;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

describe('measurement fields', function () {
    test('a field is created with a key derived from its name', function () {
        Livewire::test('pages::admin.measurement-fields')
            ->call('create')
            ->set('name', ' Shoulder to hem ')
            ->set('section', MeasurementSection::LowerBody->value)
            ->set('defaultUnit', 'cm')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal');

        $field = MeasurementField::query()->sole();

        expect($field->name)->toBe('Shoulder to hem')
            ->and($field->key)->toBe('shoulder_to_hem')
            ->and($field->section)->toBe(MeasurementSection::LowerBody)
            ->and($field->input_type)->toBe(MeasurementInputType::Number)
            ->and($field->default_unit)->toBe(MeasurementUnit::Centimeter)
            ->and($field->options)->toBeNull();
    });

    test('a field requires a section', function () {
        Livewire::test('pages::admin.measurement-fields')
            ->set('name', 'Waist')
            ->call('save')
            ->assertHasErrors(['section' => 'required']);

        expect(MeasurementField::query()->count())->toBe(0);
    });

    test('field keys must be unique', function () {
        MeasurementField::factory()->create(['key' => 'waist']);

        Livewire::test('pages::admin.measurement-fields')
            ->set('name', 'Waist')
            ->call('save')
            ->assertHasErrors(['key' => 'unique']);

        expect(MeasurementField::query()->count())->toBe(1);
    });

    test('a field rejects a unit or section outside the allowed list', function (string $property, string $value) {
        Livewire::test('pages::admin.measurement-fields')
            ->set('name', 'Waist')
            ->set($property, $value)
            ->call('save')
            ->assertHasErrors([$property]);

        expect(MeasurementField::query()->count())->toBe(0);
    })->with([
        'unit in millimetres' => ['defaultUnit', 'mm'],
        'section named arms' => ['section', 'arms'],
    ]);

    test('a select field requires options and stores one per line', function () {
        Livewire::test('pages::admin.measurement-fields')
            ->set('name', 'Neckline')
            ->set('section', MeasurementSection::UpperBody->value)
            ->set('inputType', MeasurementInputType::Select->value)
            ->call('save')
            ->assertHasErrors(['options' => 'required_if'])
            ->set('options', " Sweetheart \n\nV-neck\nSweetheart")
            ->call('save')
            ->assertHasNoErrors();

        expect(MeasurementField::query()->sole()->options)->toBe(['Sweetheart', 'V-neck']);
    });

    test('options are discarded when the field is not a select', function () {
        Livewire::test('pages::admin.measurement-fields')
            ->set('name', 'Bust')
            ->set('section', MeasurementSection::UpperBody->value)
            ->set('options', 'Leftover option')
            ->call('save')
            ->assertHasNoErrors();

        expect(MeasurementField::query()->sole()->options)->toBeNull();
    });

    test('a field used by a template cannot be deleted', function () {
        $usedField = MeasurementTemplateField::factory()->create()->field;
        $unusedField = MeasurementField::factory()->create();

        Livewire::test('pages::admin.measurement-fields')
            ->call('delete', $usedField->id)
            ->assertDispatched('toast', variant: 'danger')
            ->call('delete', $unusedField->id)
            ->assertDispatched('toast', variant: 'success');

        $this->assertModelExists($usedField);
        $this->assertModelMissing($unusedField);
    });
});

describe('measurement templates', function () {
    test('a new template opens its page so fields can be added', function () {
        Livewire::test('pages::admin.measurement-templates')
            ->call('create')
            ->set('name', 'Wedding gown')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.measurement-templates.show', MeasurementTemplate::query()->sole()));
    });

    test('template names must be unique among templates that are not deleted', function () {
        MeasurementTemplate::factory()->create(['name' => 'Groom suit']);
        MeasurementTemplate::factory()->trashed()->create(['name' => 'Veil']);

        Livewire::test('pages::admin.measurement-templates')
            ->set('name', 'Groom suit')
            ->call('save')
            ->assertHasErrors(['name' => 'unique'])
            ->set('name', 'Veil')
            ->call('save')
            ->assertHasNoErrors();
    });

    test('a template can be deactivated', function () {
        $template = MeasurementTemplate::factory()->create();

        Livewire::test('pages::admin.measurement-templates')
            ->call('edit', $template->id)
            ->set('isActive', false)
            ->call('save')
            ->assertHasNoErrors();

        expect($template->fresh()->is_active)->toBeFalse();
    });

    test('deleting a template archives it and unlinks its product categories', function () {
        $category = ProductCategory::factory()->withMeasurementTemplate()->create();
        $template = $category->measurementTemplate;

        Livewire::test('pages::admin.measurement-templates')
            ->call('delete', $template->id)
            ->assertDispatched('toast', variant: 'success');

        $this->assertSoftDeleted($template);
        expect($category->fresh()->measurement_template_id)->toBeNull();
    });
});

describe('measurement template fields', function () {
    test('a field is added to the end of the template', function () {
        $existing = MeasurementTemplateField::factory()->create(['position' => 4]);
        $template = $existing->template;
        $field = MeasurementField::factory()->create();

        Livewire::test('pages::admin.measurement-template', ['template' => $template])
            ->call('create')
            ->set('measurementFieldId', $field->id)
            ->set('unit', MeasurementUnit::Inch->value)
            ->set('isRequired', true)
            ->call('save')
            ->assertHasNoErrors();

        $added = $template->templateFields()->where('measurement_field_id', $field->id)->sole();

        expect($added->position)->toBe(5)
            ->and($added->unit)->toBe(MeasurementUnit::Inch)
            ->and($added->is_required)->toBeTrue()
            ->and($added->label)->toBeNull();
    });

    test('a template field rejects a unit that is not centimeters or inches', function () {
        $template = MeasurementTemplate::factory()->create();

        Livewire::test('pages::admin.measurement-template', ['template' => $template])
            ->set('measurementFieldId', MeasurementField::factory()->create()->id)
            ->set('unit', 'feet')
            ->call('save')
            ->assertHasErrors(['unit']);

        expect($template->templateFields()->count())->toBe(0);
    });

    test('only fields not already on the template can be picked, plus the one being edited', function () {
        $existing = MeasurementTemplateField::factory()->create();
        $unused = MeasurementField::factory()->create();
        $templateService = app(MeasurementTemplateService::class);

        expect(array_keys($templateService->addableFields($existing->template)))->toBe([$unused->id])
            ->and(array_keys($templateService->addableFields($existing->template, $existing->id)))->toEqualCanonicalizing([$unused->id, $existing->measurement_field_id]);
    });

    test('the same field cannot be added to a template twice', function () {
        $existing = MeasurementTemplateField::factory()->create();

        Livewire::test('pages::admin.measurement-template', ['template' => $existing->template])
            ->set('measurementFieldId', $existing->measurement_field_id)
            ->call('save')
            ->assertHasErrors(['measurementFieldId' => 'unique']);
    });

    test('editing a template field keeps its measurement field', function () {
        $templateField = MeasurementTemplateField::factory()->create();
        $originalFieldId = $templateField->measurement_field_id;

        Livewire::test('pages::admin.measurement-template', ['template' => $templateField->template])
            ->call('edit', $templateField->id)
            ->set('measurementFieldId', MeasurementField::factory()->create()->id)
            ->set('label', 'Full bust')
            ->call('save')
            ->assertHasNoErrors();

        expect($templateField->fresh())
            ->measurement_field_id->toBe($originalFieldId)
            ->label->toBe('Full bust');
    });

    test('a field with recorded measurements cannot be removed', function () {
        $template = MeasurementTemplate::factory()->create();
        $measuredField = MeasurementTemplateField::factory()->for($template, 'template')->create();
        $unmeasuredField = MeasurementTemplateField::factory()->for($template, 'template')->create();
        MeasurementValue::factory()->for($measuredField, 'templateField')->create();

        Livewire::test('pages::admin.measurement-template', ['template' => $template])
            ->call('remove', $measuredField->id)
            ->assertDispatched('toast', variant: 'danger')
            ->call('remove', $unmeasuredField->id)
            ->assertDispatched('toast', variant: 'success');

        $this->assertModelExists($measuredField);
        $this->assertModelMissing($unmeasuredField);
    });

    test('fields from another template cannot be changed', function () {
        $template = MeasurementTemplate::factory()->create();
        $otherTemplateField = MeasurementTemplateField::factory()->create();

        Livewire::test('pages::admin.measurement-template', ['template' => $template])
            ->call('remove', $otherTemplateField->id)
            ->assertNotFound();

        $this->assertModelExists($otherTemplateField);
    });

    test('fields can be moved up and down', function () {
        $template = MeasurementTemplate::factory()->create();
        [$bust, $waist, $hips] = MeasurementTemplateField::factory()
            ->for($template, 'template')
            ->count(3)
            ->sequence(['position' => 1], ['position' => 2], ['position' => 3])
            ->create();

        $component = Livewire::test('pages::admin.measurement-template', ['template' => $template])
            ->call('moveDown', $bust->id);

        expect($template->templateFields()->pluck('id')->all())->toBe([$waist->id, $bust->id, $hips->id]);

        $component->call('moveUp', $hips->id);

        expect($template->templateFields()->pluck('id')->all())->toBe([$waist->id, $hips->id, $bust->id]);
    });
});
