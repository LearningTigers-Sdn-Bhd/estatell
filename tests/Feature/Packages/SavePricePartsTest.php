<?php

use App\Models\ChargeItem;
use App\Models\PackagePricePartAmount;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlanPart;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/PricePartsSetup.php';

/** @return array<string, mixed> The Pricing tab's payload with one price of 1,853.02 and one new part. */
function partsPayload(array $setup, array $part = [], array $price = [], array $overrides = []): array
{
    return [
        'weekdays' => ['monday'],
        'parts' => [['id' => null, 'name' => 'Selingan, SOURC', 'charge_item_id' => $setup['item']->id, 'single_supplement_amount' => '', ...$part]],
        'prices' => [[
            'id' => $setup['price']->id, 'room_type_id' => $setup['roomType']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'amount' => '1853.02',
            'part_amounts' => [['part' => 0, 'property_age_group_id' => null, 'amount' => '1322.02']],
            ...$price,
        ]],
        ...$overrides,
    ];
}

function savePricePartsPage(array $setup, array $payload)
{
    return test()->actingAs($setup['owner'])->put(route('settings.rate-plans.pricing.package.update', [$setup['property']->code, $setup['plan']]), $payload);
}

test('a new part saves with its amounts, and saving the same again logs nothing', function () {
    $setup = pricePartsSetup();

    savePricePartsPage($setup, partsPayload($setup))->assertSessionHasNoErrors();

    $part = RatePlanPart::query()->sole();
    expect($part->only(['name', 'rate_plan_id', 'charge_item_id', 'single_supplement_amount']))->toBe(['name' => 'Selingan, SOURC', 'rate_plan_id' => $setup['plan']->id, 'charge_item_id' => $setup['item']->id, 'single_supplement_amount' => '0.00'])
        ->and(PackagePricePartAmount::query()->sole()->amount)->toBe('1322.02')
        ->and(quotedParts(quotePriceParts($setup)))->toBe(['Selingan, SOURC' => '2644.04']);

    savePricePartsPage($setup, partsPayload($setup, ['id' => $part->id]))->assertSessionHasNoErrors();

    expect(RatePlanPart::query()->sole()->id)->toBe($part->id)
        ->and(Activity::query()->where('event', 'rate_plan.package_pricing_updated')->count())->toBe(1);
});

test('a page that does not send parts keeps them, and an empty list removes them', function () {
    $setup = pricePartsSetup();
    $payload = partsPayload($setup);
    unset($payload['parts'], $payload['prices'][0]['part_amounts']);

    savePricePartsPage($setup, $payload)->assertSessionHasNoErrors();
    expect(RatePlanPart::query()->count())->toBe(1)->and(PackagePricePartAmount::query()->count())->toBe(1);

    savePricePartsPage($setup, [...$payload, 'parts' => []])->assertSessionHasNoErrors();
    expect(RatePlanPart::query()->count())->toBe(0)->and(PackagePricePartAmount::query()->count())->toBe(0);
});

test('parts above a price, a child price or the single supplement are refused', function (string $case, string $error) {
    $setup = pricePartsSetup();
    $child = PropertyAgeGroup::factory()->for($setup['property'])->create();
    $error = str_replace('{child}', (string) $child->id, $error);
    $payload = match ($case) {
        'price' => partsPayload($setup, price: ['amount' => '1322.01']),
        'child' => partsPayload($setup, price: ['child_amounts' => [['property_age_group_id' => $child->id, 'amount' => '100.00']], 'part_amounts' => [['part' => 0, 'property_age_group_id' => $child->id, 'amount' => '100.01']]]),
        'supplement' => partsPayload($setup, ['single_supplement_amount' => '0.01']),
    };

    savePricePartsPage($setup, $payload)->assertSessionHasErrors($error);
    expect(RatePlanPart::query()->sole()->id)->toBe($setup['part']->id);
})->with([
    ['price', 'prices.0.parts'],
    ['child', 'prices.0.child_parts.{child}'],
    ['supplement', 'parts.0.single_supplement_amount'],
]);

test('a charge item of another property is refused', function () {
    $setup = pricePartsSetup();

    savePricePartsPage($setup, partsPayload($setup, ['charge_item_id' => ChargeItem::factory()->create()->id]))->assertSessionHasErrors('parts.0.charge_item_id');
});

test('the Pricing tab shows the parts and the taxes of each charge item, and saves the fee setting', function () {
    $setup = pricePartsSetup();
    savePricePartsPage($setup, partsPayload($setup, ['id' => $setup['part']->id], overrides: ['split_policy_fees' => true]))->assertSessionHasNoErrors();

    $this->actingAs($setup['owner'])->get(route('settings.rate-plans.pricing.edit', [$setup['property']->code, $setup['plan']]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('parts.0.name', 'Selingan, SOURC')
            ->where('prices.0.partAmounts.0.amount', '1322.02')
            ->where('splitPolicyFees', true)
            ->where('chargeItems', fn ($items): bool => collect($items)->firstWhere('id', $setup['item']->id)['taxes'] === 'No tax'));
});

test('the preview shows the own part, the tax and the total of the typed prices', function () {
    $setup = pricePartsSetup();

    $this->actingAs($setup['owner'])->postJson(route('settings.rate-plans.pricing.parts.preview', [$setup['property']->code, $setup['plan']]), ['rows' => [
        ['amount' => '1853.02', 'parts' => [['charge_item_id' => $setup['item']->id, 'amount' => '1322.02']]],
        ['amount' => '', 'parts' => []],
        ['amount' => '100', 'parts' => [['charge_item_id' => null, 'amount' => '100.01']]],
    ]])->assertOk()->assertExactJson(['rows' => [['own' => '531.00', 'tax' => '42.48', 'total' => '1895.50'], null, null]]);
});
