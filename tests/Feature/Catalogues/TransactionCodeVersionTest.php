<?php

use App\Actions\Catalogues\UpdateChargeItem;
use App\Actions\Catalogues\UpdateTax;
use App\Data\Catalogues\TaxInputData;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\TransactionCodeVersion;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * A charge item made on 2026-10-01 on a property trading on business date 2026-10-14.
 *
 * @return array{owner: User, property: Property, chargeItem: ChargeItem}
 */
function codeVersionSetup(): array
{
    $owner = User::factory()->owner()->create(['name' => 'Aina']);
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-14']);
    $transactionCode = TransactionCode::factory()->for($property)->create(['code' => 'BIKE', 'name' => 'Bike hire', 'created_at' => '2026-10-01 03:00:00']);
    $chargeItem = ChargeItem::factory()->for($property)->for($transactionCode)->create(['name' => 'Bike hire']);

    return ['owner' => $owner, 'property' => $property, 'chargeItem' => $chargeItem];
}

/**
 * @param  array<string, mixed>  $overrides
 */
function codeVersionSave(User $actor, ChargeItem $chargeItem, array $overrides = []): void
{
    $chargeItem->load('transactionCode.applicableTaxes');

    app(UpdateChargeItem::class)($actor, $chargeItem, [
        'name' => $chargeItem->name,
        'code' => $chargeItem->transactionCode->code,
        'category' => $chargeItem->transactionCode->category->value,
        'description' => $chargeItem->description,
        'default_amount' => $chargeItem->default_amount,
        'charging_unit' => $chargeItem->charging_unit->value,
        'allow_override' => $chargeItem->allow_override,
        'active' => $chargeItem->active,
        'tax_ids' => [],
        ...$overrides,
    ]);
}

test('the first code change records the original code from its creation date and the new code from the business date', function () {
    ['owner' => $owner, 'property' => $property, 'chargeItem' => $chargeItem] = codeVersionSetup();

    codeVersionSave($owner, $chargeItem, ['code' => 'BICYCLE']);

    $versions = TransactionCodeVersion::query()->orderBy('effective_from')->get();

    expect($versions)->toHaveCount(2)
        ->and($versions[0]->only(['code', 'name', 'changed_by_id', 'property_id']))->toBe(['code' => 'BIKE', 'name' => 'Bike hire', 'changed_by_id' => null, 'property_id' => $property->id])
        ->and($versions[0]->effective_from->toDateString())->toBe('2026-10-01')
        ->and($versions[1]->only(['code', 'name', 'changed_by_id']))->toBe(['code' => 'BICYCLE', 'name' => 'Bike hire', 'changed_by_id' => $owner->id])
        ->and($versions[1]->effective_from->toDateString())->toBe('2026-10-14');
});

test('changes on the same business date keep one version with the last code and name', function () {
    ['owner' => $owner, 'chargeItem' => $chargeItem] = codeVersionSetup();

    codeVersionSave($owner, $chargeItem, ['code' => 'BICYCLE']);
    codeVersionSave($owner, $chargeItem->refresh(), ['code' => 'CYCLE', 'name' => 'Cycle hire']);

    expect(TransactionCodeVersion::query()->where('effective_from', '2026-10-14')->sole()->only(['code', 'name']))
        ->toBe(['code' => 'CYCLE', 'name' => 'Cycle hire'])
        ->and(TransactionCodeVersion::query()->count())->toBe(2);
});

test('a save that keeps the code and name records no version', function () {
    ['owner' => $owner, 'chargeItem' => $chargeItem] = codeVersionSetup();

    codeVersionSave($owner, $chargeItem, ['default_amount' => '25.00', 'active' => false]);

    expect(TransactionCodeVersion::query()->count())->toBe(0);
});

test('before go-live a change takes the property date', function () {
    $owner = User::factory()->owner()->create();
    PropertySetting::factory()->for($owner->property)->create(['currency' => 'MYR', 'time_zone' => 'Asia/Kuala_Lumpur']);
    $chargeItem = ChargeItem::factory()->for($owner->property)->create();

    codeVersionSave($owner, $chargeItem, ['code' => 'NEW_CODE']);

    expect(TransactionCodeVersion::query()->where('code', 'NEW_CODE')->sole()->effective_from->toDateString())->toBe('2026-10-14');
});

test('renaming a tax records the version of its posting code', function () {
    ['owner' => $owner, 'property' => $property] = codeVersionSetup();
    $tax = Tax::factory()->for($property)->create(['name' => 'Service charge', 'code' => 'SC']);

    $input = TaxInputData::fromModel($tax);
    $input->name = 'Service fee';
    $input->code = 'SF';

    app(UpdateTax::class)($owner, $tax, $input);

    expect(TransactionCodeVersion::query()->where('transaction_code_id', $tax->transaction_code_id)->where('effective_from', '2026-10-14')->sole()->only(['code', 'name']))
        ->toBe(['code' => 'TAX_SF', 'name' => 'Service fee']);
});

test('the edit page lists the code history newest first', function () {
    ['owner' => $owner, 'property' => $property, 'chargeItem' => $chargeItem] = codeVersionSetup();
    codeVersionSave($owner, $chargeItem, ['code' => 'BICYCLE']);

    $this->actingAs($owner)
        ->get(route('settings.charge-items.edit', [$property->code, $chargeItem]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('chargeItem.codeHistory', 2)
            ->where('chargeItem.codeHistory.0', ['effectiveFrom' => '2026-10-14', 'code' => 'BICYCLE', 'name' => 'Bike hire', 'changedBy' => 'Aina'])
            ->where('chargeItem.codeHistory.1', ['effectiveFrom' => '2026-10-01', 'code' => 'BIKE', 'name' => 'Bike hire', 'changedBy' => null]));
});
