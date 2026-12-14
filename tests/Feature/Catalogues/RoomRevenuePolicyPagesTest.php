<?php

use App\Actions\Catalogues\SeedRoomRevenuePolicies;
use App\Actions\Catalogues\SeedTaxes;
use App\Actions\Catalogues\SeedTransactionCodes;
use App\Enums\DefaultRoleEnum;
use App\Enums\PolicyChargeMode;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Tax;
use App\Models\User;
use App\Services\Property\CountryProfiles;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/NavigationHelpers.php';

function policyProperty(User $owner): Property
{
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    app(SeedTransactionCodes::class)($property, CountryProfiles::for('MY'));
    app(SeedTaxes::class)($property, CountryProfiles::for('MY'));
    app(SeedRoomRevenuePolicies::class)($property);
    $property->taxes()->where('code', 'SST')->update(['enabled' => true]);
    $property->taxes()->where('code', 'TTX')->update(['enabled' => false]);
    $sst = $property->taxes()->where('code', 'SST')->sole();
    foreach ([SystemTransactionCode::RoomRevenue, ...SystemTransactionCode::policyCases()] as $code) {
        $property->transactionCodes()->where('system_key', $code->value)->sole()->applicableTaxes()->sync([$sst->id]);
    }

    return $property;
}

/** @return array<string, mixed> */
function policyInput(array $overrides = []): array
{
    return [
        'own_taxes' => false, 'charge_mode' => 'percentage', 'percent' => '50', 'percent_basis' => 'booked_rate', 'applies_to' => 'first_night',
        'steps' => [['days_before' => 0, 'percent' => '50']], 'text_en' => 'Half a night.', 'text_ms' => 'Separuh malam.', ...$overrides,
    ];
}

test('each policy tab renders its form, options and a free preview', function (string $slug, array $scopes) {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->get(route('settings.room-revenue.policies.show', [$property->code, $slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/room-revenue/policy')
            ->where('tab', $slug)
            ->where('policy.chargeMode', 'free')
            ->where('scopes', fn ($options) => collect($options)->pluck('value')->all() === $scopes)
            ->has('chargeModes', 3)
            ->has('rateBases', 2)
            ->where('locales.0.value', 'en')
            ->where('preview.sampleNight', '100.00')
            ->where('preview.lines.0.free', true)
            ->where('navigation.active', 'products')
            ->tap(fn (Assert $page) => expect(navItem($page, 'products', 'Room revenue')['active'])->toBeTrue()));
})->with([
    'no-show' => ['no-show', ['nightly', 'whole_stay']],
    'cancellation' => ['cancellation', ['first_night', 'whole_stay']],
    'early departure' => ['early-departure', ['unused_nights']],
    'late check-out' => ['late-checkout', ['one_charge']],
]);

test('an unknown tab is not found', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->get(route('settings.room-revenue.policies.show', [$property->code, 'room']))->assertNotFound();
});

test('the preview charges the sample stay with the code taxes and does not save', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $url = route('settings.room-revenue.policies.preview', [$property->code, 'cancellation']);

    $steps = [['days_before' => 0, 'percent' => '75'], ['days_before' => 30, 'percent' => '0'], ['days_before' => 15, 'percent' => '50']];

    $this->actingAs($owner)->postJson($url, policyInput(['applies_to' => 'whole_stay', 'steps' => $steps]))
        ->assertOk()
        ->assertJsonCount(3, 'lines')
        ->assertJsonPath('lines.0.label', 'Cancelled 30 days before arrival')
        ->assertJsonPath('lines.0.free', true)
        ->assertJsonPath('lines.0.steps.0', 'Free at this step: MYR 0.00.')
        ->assertJsonPath('lines.1.label', 'Cancelled 15 days before arrival')
        ->assertJsonPath('lines.1.net', '150.00')
        ->assertJsonPath('lines.2.label', 'Cancelled on the arrival day')
        ->assertJsonPath('lines.2.net', '225.00')
        ->assertJsonPath('lines.2.localTotal', '243.00');

    expect($property->roomRevenuePolicies()->where('charge_mode', '!=', PolicyChargeMode::Free->value)->count())->toBe(0);
});

test('the early departure preview charges the unused nights and a fixed amount is one charge', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'early-departure']), policyInput())
        ->assertJsonPath('lines.0.net', '100.00')
        ->assertJsonPath('lines.0.steps', [
            '3 booked nights − 1 night stayed = 2 unused nights.',
            '2 nights × MYR 100.00 = MYR 200.00.',
            'MYR 200.00 × 50.00% = MYR 100.00.',
        ])
        ->assertJsonPath('lines.0.taxBreakdown.localNet', '100.00')
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.localAmount', '8.00')
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.inclusive', false)
        ->assertJsonPath('lines.0.localTotal', '108.00');

    $this->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'no-show']), ['own_taxes' => false, 'charge_mode' => 'fixed_amount', 'amount' => '40', 'applies_to' => 'whole_stay', 'text_en' => 'x', 'text_ms' => 'y'])
        ->assertJsonPath('lines.0.net', '40.00')
        ->assertJsonPath('lines.0.steps.0', 'Fixed fee × 1 charge = MYR 40.00.');
});

test('a free policy explains why the example has no charge or tax', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'early-departure']), policyInput(['charge_mode' => 'free']))
        ->assertJsonPath('lines.0.free', true)
        ->assertJsonPath('lines.0.steps', [
            '3 booked nights − 1 night stayed = 2 unused nights.',
            'Free policy: MYR 0.00.',
            'No charge, so no taxes are added.',
        ])
        ->assertJsonPath('lines.0.taxBreakdown', null);
});

test('the example separates included taxes from the policy charge', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $property->taxes()->where('code', 'SST')->update(['is_inclusive' => true]);

    $this->actingAs($owner)->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'no-show']), policyInput(['charge_mode' => 'fixed_amount', 'amount' => '108', 'applies_to' => 'nightly']))
        ->assertJsonPath('lines.0.net', '108.00')
        ->assertJsonPath('lines.0.taxBreakdown.localNet', '100.00')
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.inclusive', true)
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.localAmount', '8.00')
        ->assertJsonPath('lines.0.localTotal', '108.00');
});

test('saving a policy stores it, flashes and redirects to its tab', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $steps = [['days_before' => 30, 'percent' => '30'], ['days_before' => 15, 'percent' => '50'], ['days_before' => 1, 'percent' => '75']];

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'cancellation']), policyInput(['steps' => $steps]))
        ->assertRedirect(route('settings.room-revenue.policies.show', [$property->code, 'cancellation']))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Cancellation policy saved.']);

    $policy = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::CancellationRevenue->value)->sole();

    expect($policy->charge_mode)->toBe(PolicyChargeMode::Percentage)
        ->and($policy->percent)->toBeNull()
        ->and($policy->applies_to)->toBe(PolicyScope::FirstNight)
        ->and($policy->text_ms)->toBe('Separuh malam.');

    $this->get(route('settings.room-revenue.policies.show', [$property->code, 'cancellation']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('policy.steps', [
                ['daysBefore' => 30, 'amount' => null, 'percent' => '30.00'],
                ['daysBefore' => 15, 'amount' => null, 'percent' => '50.00'],
                ['daysBefore' => 1, 'amount' => null, 'percent' => '75.00'],
            ]));
});

test('a tab with one scope sets it, and steps are for cancellation only', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $input = policyInput();
    unset($input['applies_to']);

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'late-checkout']), $input)->assertSessionHasNoErrors();

    $policy = $property->roomRevenuePolicies()->where('code', SystemTransactionCode::LateCheckoutRevenue->value)->sole();
    expect($policy->applies_to)->toBe(PolicyScope::OneCharge)->and($policy->percent)->toBe('50.00')->and($policy->steps()->count())->toBe(0);
});

test('the cancellation steps are validated', function (array $steps, string $field) {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'cancellation']), policyInput(['steps' => $steps]))
        ->assertSessionHasErrors($field);
})->with([
    'no steps' => [[], 'steps'],
    'the same days twice' => [[['days_before' => 7, 'percent' => '10'], ['days_before' => 7, 'percent' => '20']], 'steps.0.days_before'],
    'a percent over 100' => [[['days_before' => 0, 'percent' => '101']], 'steps.0.percent'],
    'days over a year' => [[['days_before' => 366, 'percent' => '10']], 'steps.0.days_before'],
    'no charge' => [[['days_before' => 3]], 'steps.0.percent'],
]);

test('the form is validated per charge mode and per tab', function (array $overrides, string $field) {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'no-show']), policyInput($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'a scope the tab does not allow' => [['applies_to' => 'unused_nights'], 'applies_to'],
    'a percentage over 100' => [['percent' => '101'], 'percent'],
    'a percentage without a basis' => [['percent_basis' => null], 'percent_basis'],
    'a fixed amount that is zero' => [['charge_mode' => 'fixed_amount', 'amount' => '0'], 'amount'],
    'an empty text' => [['text_ms' => ''], 'text_ms'],
    'an unknown mode' => [['charge_mode' => 'half'], 'charge_mode'],
]);

test('policy routes enforce settings permission and property scoping', function () {
    $frontDesk = User::factory()->withRole(DefaultRoleEnum::FrontDesk)->create();
    $owner = User::factory()->owner()->create();
    $otherProperty = Property::factory()->create();

    $this->actingAs($frontDesk)->get(route('settings.room-revenue.policies.show', [$frontDesk->property->code, 'no-show']))->assertForbidden();
    $this->put(route('settings.room-revenue.policies.update', [$frontDesk->property->code, 'no-show']), policyInput())->assertForbidden();
    $this->postJson(route('settings.room-revenue.policies.preview', [$frontDesk->property->code, 'no-show']), policyInput())->assertForbidden();

    $this->actingAs($owner)->get(route('settings.room-revenue.policies.show', [$otherProperty->code, 'no-show']))->assertNotFound();
});

function codeTaxIds(Property $property, SystemTransactionCode $code): array
{
    return $property->transactionCodes()->where('system_key', $code->value)->sole()->applicableTaxes()->pluck('taxes.id')->sort()->values()->all();
}

test('a policy with its own taxes links them to its code and the page shows them', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $sst = $property->taxes()->where('code', 'SST')->sole();
    $tourism = $property->taxes()->where('code', 'TTX')->sole();

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'cancellation']), policyInput(['own_taxes' => true, 'tax_ids' => [$tourism->id]]))
        ->assertSessionHasNoErrors();

    expect(codeTaxIds($property, SystemTransactionCode::CancellationRevenue))->toBe([$tourism->id])
        ->and(codeTaxIds($property, SystemTransactionCode::NoShowRevenue))->toBe([$sst->id])
        ->and($property->roomRevenuePolicies()->where('code', SystemTransactionCode::CancellationRevenue->value)->sole()->own_taxes)->toBeTrue();
    $this->assertDatabaseHas('activity_log', ['event' => 'room_revenue_policy.updated']);

    $this->get(route('settings.room-revenue.policies.show', [$property->code, 'cancellation']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('policy.ownTaxes', true)
            ->where('policy.taxIds', [$tourism->id])
            ->where('roomTaxIds', [$sst->id])
            ->has('taxes', 2));
});

test('saving the Taxes tab keeps a policy with its own taxes and updates the rest', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $sst = $property->taxes()->where('code', 'SST')->sole();
    $tourism = $property->taxes()->where('code', 'TTX')->sole();
    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'cancellation']), policyInput(['own_taxes' => true, 'tax_ids' => []]));

    $this->put(route('settings.room-revenue.update', $property->code), ['tax_ids' => [$sst->id, $tourism->id]])->assertSessionHasNoErrors();

    expect(codeTaxIds($property, SystemTransactionCode::CancellationRevenue))->toBe([])
        ->and(codeTaxIds($property, SystemTransactionCode::RoomRevenue))->toBe([$sst->id, $tourism->id])
        ->and(codeTaxIds($property, SystemTransactionCode::NoShowRevenue))->toBe([$sst->id, $tourism->id]);
});

test('turning own taxes off links the code to the Taxes tab selection again', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $sst = $property->taxes()->where('code', 'SST')->sole();
    $url = route('settings.room-revenue.policies.update', [$property->code, 'no-show']);
    $this->actingAs($owner)->put($url, policyInput(['own_taxes' => true, 'tax_ids' => [], 'applies_to' => 'nightly']));
    expect(codeTaxIds($property, SystemTransactionCode::NoShowRevenue))->toBe([]);

    $this->put($url, policyInput(['own_taxes' => false, 'tax_ids' => [999], 'applies_to' => 'nightly']))->assertSessionHasNoErrors();

    expect(codeTaxIds($property, SystemTransactionCode::NoShowRevenue))->toBe([$sst->id])
        ->and($property->roomRevenuePolicies()->where('code', SystemTransactionCode::NoShowRevenue->value)->sole()->own_taxes)->toBeFalse();
});

test('own taxes must be chosen from the property taxes', function (array $overrides, string $field) {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $foreign = Tax::factory()->create();

    $input = policyInput($overrides);
    $input['tax_ids'] = ($overrides['tax_ids'] ?? null) === 'foreign' ? [$foreign->id] : ($overrides['tax_ids'] ?? null);
    if ($input['tax_ids'] === null) {
        unset($input['tax_ids']);
    }

    $this->actingAs($owner)->put(route('settings.room-revenue.policies.update', [$property->code, 'no-show']), $input)->assertSessionHasErrors($field);
})->with([
    'a tax of another property' => [['own_taxes' => true, 'tax_ids' => 'foreign'], 'tax_ids.0'],
    'no tax list' => [['own_taxes' => true], 'tax_ids'],
    'no own taxes flag' => [['own_taxes' => null], 'own_taxes'],
]);

test('the preview uses the unsaved own taxes', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);
    $tourism = $property->taxes()->where('code', 'TTX')->sole();
    $tourism->update(['enabled' => true]);

    $this->actingAs($owner)->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'no-show']), policyInput(['own_taxes' => true, 'tax_ids' => [$tourism->id], 'applies_to' => 'whole_stay', 'percent' => '100']))
        ->assertOk()
        ->assertJsonPath('lines.0.net', '300.00')
        ->assertJsonPath('lines.0.localTotal', '300.00')
        ->assertJsonPath('lines.0.foreignTotal', '310.00')
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.localAmount', null)
        ->assertJsonPath('lines.0.taxBreakdown.lines.0.foreignAmount', '10.00');
});

test('a nightly no-show example shows one missed night and a guest who never comes', function () {
    $owner = User::factory()->owner()->create();
    $property = policyProperty($owner);

    $this->actingAs($owner)->postJson(route('settings.room-revenue.policies.preview', [$property->code, 'no-show']), policyInput(['charge_mode' => 'fixed_amount', 'amount' => '40', 'applies_to' => 'nightly', 'own_taxes' => true, 'tax_ids' => []]))
        ->assertJsonPath('lines.0.label', 'Guest misses night 1 and arrives on night 2')
        ->assertJsonPath('lines.0.net', '40.00')
        ->assertJsonPath('lines.0.steps.0', 'Fixed fee × 1 missed night = MYR 40.00.')
        ->assertJsonPath('lines.1.label', 'Guest does not arrive on any night')
        ->assertJsonPath('lines.1.net', '120.00')
        ->assertJsonPath('lines.1.steps.0', 'Fixed fee × 3 missed nights = MYR 120.00.');
});
