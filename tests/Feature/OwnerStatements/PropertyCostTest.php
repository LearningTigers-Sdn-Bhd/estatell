<?php

use App\Actions\OwnerStatements\CreatePropertyCost;
use App\Enums\CostRecurrence;
use App\Enums\CostScope;
use App\Enums\PermissionEnum;
use App\Features\UnitOwners;
use App\Models\BusinessDate;
use App\Models\OwnerStatement;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use App\Services\OwnerStatements\StatementBreakdown;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/OwnerStatementWorld.php';

beforeEach(function () {
    $this->withoutVite();
    $this->property = statementProperty();
    $this->staff = User::factory()->for($this->property)
        ->withPermissions([PermissionEnum::OwnerStatementsView, PermissionEnum::OwnerStatementsManage])->create();
    $this->url = route('finance.property-costs.index', ['property' => $this->property]);
    $this->actingAs($this->staff)->from($this->url);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function propertyCostPayload(array $overrides = []): array
{
    return [
        'name' => ' Utilities ',
        'category' => 'utilities',
        'amount' => '86.05',
        'recurrence' => 'once',
        'starts_on' => '2026-09',
        'scope' => 'all_units',
        'allocation' => 'equally',
        ...$overrides,
    ];
}

test('staff can add a cost for chosen units and replace or clear the selection', function () {
    $first = Room::factory()->for($this->property)->create();
    $second = Room::factory()->for($this->property)->create();

    $this->post($this->url, propertyCostPayload([
        'scope' => 'chosen_units',
        'room_ids' => [$first->id],
        'property_id' => statementProperty()->id,
        'archived_at' => now()->toISOString(),
    ]))->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
    $cost = $this->property->propertyCosts()->sole();

    expect($cost->name)->toBe('Utilities')
        ->and($cost->amount)->toBe('86.05')
        ->and($cost->starts_on->toDateString())->toBe('2026-09-01')
        ->and($cost->archived_at)->toBeNull()
        ->and($cost->created_by)->toBe($this->staff->id);
    expect($cost->rooms()->sole()->id)->toBe($first->id);
    $this->assertDatabaseHas('property_cost_rooms', [
        'property_cost_id' => $cost->id,
        'room_id' => $first->id,
        'property_id' => $this->property->id,
    ]);

    $this->put("$this->url/$cost->id", propertyCostPayload([
        'scope' => 'chosen_units',
        'room_ids' => [$second->id],
        'recurrence' => 'monthly',
        'ends_on' => '2026-10',
    ]))->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

    expect($cost->rooms()->sole()->id)->toBe($second->id)
        ->and($cost->refresh()->ends_on?->toDateString())->toBe('2026-10-31');

    $this->put("$this->url/$cost->id", propertyCostPayload())
        ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');

    expect($cost->rooms()->exists())->toBeFalse()
        ->and($cost->refresh()->scope)->toBe(CostScope::AllUnits)
        ->and($cost->ends_on)->toBeNull();

    $entries = Activity::forSubject($cost)->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe(['property-cost.created', 'property-cost.updated', 'property-cost.updated'])
        ->and($entries->pluck('properties.property_id')->unique()->all())->toBe([$this->property->id]);
});

test('a view-only user can list costs but cannot write', function () {
    $reader = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsView])->create();
    $cost = makePropertyCost($this->property);

    $this->actingAs($reader)->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->component('finance/property-costs/index')
        ->has('costs', 1)
        ->where('canManage', false));
    $this->post($this->url, propertyCostPayload())->assertForbidden();
    $this->put("$this->url/$cost->id", propertyCostPayload())->assertForbidden();
    $this->post("$this->url/$cost->id/stop", ['month' => '2027-06'])->assertForbidden();
    $this->delete("$this->url/$cost->id")->assertForbidden();

    expect(Activity::forSubject($cost)->exists())->toBeFalse()
        ->and($this->property->propertyCosts()->count())->toBe(1);
});

test('the cost page needs view permission and the feature flag', function () {
    $user = User::factory()->for($this->property)->withPermissions([PermissionEnum::OwnerStatementsManage])->create();
    $this->actingAs($user)->get($this->url)->assertForbidden();

    Feature::for($this->property)->deactivate(UnitOwners::class);
    $this->actingAs($this->staff)->get($this->url)->assertNotFound();
    $this->post($this->url, propertyCostPayload())->assertNotFound();
});

test('a foreign cost is invisible and each write returns 404', function () {
    $other = makePropertyCost(statementProperty());

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page->has('costs', 0));
    $this->put("$this->url/$other->id", propertyCostPayload())->assertNotFound();
    $this->post("$this->url/$other->id/stop", ['month' => '2027-06'])->assertNotFound();
    $this->delete("$this->url/$other->id")->assertNotFound();

    expect(Activity::forSubject($other)->exists())->toBeFalse();
});

test('foreign room ids fail validation without writing a cost or replacing its units', function () {
    $room = Room::factory()->for($this->property)->create();
    $foreign = Room::factory()->for(statementProperty())->create();
    $cost = makePropertyCost($this->property, rooms: [$room]);
    $payload = propertyCostPayload(['scope' => 'chosen_units', 'room_ids' => [$foreign->id]]);

    $this->post($this->url, $payload)->assertSessionHasErrors('room_ids.0');
    $this->put("$this->url/$cost->id", $payload)->assertSessionHasErrors('room_ids.0');

    expect($this->property->propertyCosts()->count())->toBe(1)
        ->and($cost->rooms()->sole()->id)->toBe($room->id)
        ->and(Activity::forSubject($cost)->exists())->toBeFalse();
});

test('chosen units require a room sold by room', function (bool $chooseBed, string $message) {
    $roomType = RoomType::factory()->for($this->property)->bed()->create();
    $bed = Room::factory()->for($this->property)->for($roomType)->create();
    $payload = propertyCostPayload(['scope' => 'chosen_units', 'room_ids' => $chooseBed ? [$bed->id] : []]);
    $cost = makePropertyCost($this->property);

    $this->post($this->url, $payload)->assertInertiaFlash('toast.message', $message);
    $this->put("$this->url/$cost->id", $payload)->assertInertiaFlash('toast.message', $message);

    expect($this->property->propertyCosts()->count())->toBe(1)
        ->and($cost->refresh()->scope)->toBe(CostScope::AllUnits)
        ->and($cost->rooms()->exists())->toBeFalse()
        ->and(Activity::forSubject($cost)->exists())->toBeFalse();
})->with([
    'missing rooms' => [false, 'Choose at least one unit.'],
    'bed room type' => [true, 'Choose rooms sold as units at this property.'],
]);

test('monthly costs refuse an end before the start and amounts keep two decimal places', function () {
    $cost = makePropertyCost($this->property);
    $payload = propertyCostPayload(['recurrence' => 'monthly', 'ends_on' => '2026-08']);

    $this->post($this->url, $payload)->assertInertiaFlash('toast.type', 'error');
    $this->put("$this->url/$cost->id", $payload)->assertInertiaFlash('toast.type', 'error');
    $this->post($this->url, propertyCostPayload(['amount' => '86.005']))->assertSessionHasErrors('amount');
    $this->post($this->url, propertyCostPayload(['amount' => '0.00']))->assertSessionHasErrors('amount');

    expect($this->property->propertyCosts()->count())->toBe(1)
        ->and($cost->refresh()->recurrence)->toBe(CostRecurrence::Once)
        ->and(Activity::forSubject($cost)->exists())->toBeFalse();
});

test('only a monthly cost can stop and its last month is inclusive', function () {
    $once = makePropertyCost($this->property);
    $monthly = makePropertyCost($this->property, [
        'recurrence' => CostRecurrence::Monthly,
        'starts_on' => '2027-04-17',
    ]);

    $this->post("$this->url/$once->id/stop", ['month' => '2027-05'])
        ->assertInertiaFlash('toast.message', 'Only monthly costs can stop repeating.');
    $this->post("$this->url/$monthly->id/stop", ['month' => '2027-03'])
        ->assertInertiaFlash('toast.message', 'Choose a month on or after the start month.');
    $this->post("$this->url/$monthly->id/stop", ['month' => '2027-04'])
        ->assertSessionHasNoErrors()->assertInertiaFlash('toast.type', 'success');
    $this->post("$this->url/$monthly->id/stop", ['month' => '2027-04'])->assertSessionHasNoErrors();

    expect($once->refresh()->ends_on)->toBeNull()
        ->and(Activity::forSubject($once)->exists())->toBeFalse()
        ->and($monthly->refresh()->ends_on?->toDateString())->toBe('2027-04-30');
    $entry = Activity::forSubject($monthly)->sole();
    expect($entry->event)->toBe('property-cost.stopped')
        ->and($entry->properties->get('property_id'))->toBe($this->property->id);
});

test('archiving keeps the cost and its room rows and refuses subsequent changes', function () {
    $room = Room::factory()->for($this->property)->create();
    $cost = makePropertyCost($this->property, ['recurrence' => CostRecurrence::Monthly], [$room]);

    $this->delete("$this->url/$cost->id")->assertInertiaFlash('toast.type', 'success');
    $this->delete("$this->url/$cost->id")->assertInertiaFlash('toast.type', 'error');
    $this->put("$this->url/$cost->id", propertyCostPayload())->assertInertiaFlash('toast.type', 'error');
    $this->post("$this->url/$cost->id/stop", ['month' => '2027-06'])->assertInertiaFlash('toast.type', 'error');

    expect($cost->refresh()->archived_at)->not->toBeNull()
        ->and($cost->ends_on)->toBeNull()
        ->and($cost->rooms()->sole()->id)->toBe($room->id);
    $entry = Activity::forSubject($cost)->sole();
    expect($entry->event)->toBe('property-cost.archived')
        ->and($entry->properties->get('property_id'))->toBe($this->property->id);
});

test('All shows ended and archived costs and the month filter shows only applicable costs', function () {
    $room = Room::factory()->for($this->property)->create(['number' => 'A-01']);
    $bedType = RoomType::factory()->for($this->property)->bed()->create();
    Room::factory()->for($this->property)->for($bedType)->create();
    $once = makePropertyCost($this->property, ['name' => 'Cleaning'], [$room]);
    $ended = makePropertyCost($this->property, [
        'recurrence' => CostRecurrence::Monthly,
        'starts_on' => '2027-03-01',
        'ends_on' => '2027-04-30',
    ]);
    makePropertyCost($this->property, ['archived_at' => now()]);

    $this->get($this->url)->assertInertia(fn (Assert $page) => $page
        ->has('costs', 3)
        ->has('rooms', 1)
        ->where('rooms.0.id', $room->id)
        ->where('canManage', true));

    $this->get("$this->url?month=2027-05")->assertInertia(fn (Assert $page) => $page
        ->where('month', '2027-05')
        ->where('currency.code', 'MYR')
        ->has('costs', 1)
        ->where('costs.0.id', $once->id)
        ->where('costs.0.amount', '300.00')
        ->where('costs.0.roomIds', [$room->id])
        ->where('costs.0.roomNumbers', ['A-01']));

    $this->get("$this->url?month=2027-04")->assertInertia(fn (Assert $page) => $page
        ->has('costs', 1)->where('costs.0.id', $ended->id));
    $this->get("$this->url?month=2027-13")->assertNotFound();
});

test('a cost month outside 2000 to 2099 is refused so the month picker stays bounded', function (string $month) {
    $this->post($this->url, propertyCostPayload(['starts_on' => $month]))->assertSessionHasErrors('starts_on');
})->with(['0001-01', '1999-12', '9999-12']);

test('the summary counts a month the way the filter does and splits it by category', function () {
    makePropertyCost($this->property, ['category' => 'utilities', 'amount' => '100.10', 'recurrence' => 'monthly', 'starts_on' => '2026-01-01', 'ends_on' => '2026-09-30']);
    makePropertyCost($this->property, ['category' => 'cleaning', 'amount' => '50.00', 'recurrence' => 'once', 'starts_on' => '2026-09-15']);
    makePropertyCost($this->property, ['category' => 'cleaning', 'amount' => '999.00', 'recurrence' => 'once', 'starts_on' => '2026-08-10']);

    $this->get("$this->url?month=2026-09")->assertInertia(fn (Assert $page) => $page
        ->where('summary.total', '150.10')
        ->where('summary.previousTotal', '1099.10')
        ->where('summary.recurring', '100.10')
        ->where('summary.oneOff', '50.00')
        ->where('summary.categories.0.category', 'utilities')
        ->has('summary.trend', 9)
        ->where('summary.trend.0.month', '2026-01')
        ->where('summary.trend.8.month', '2026-09'));
});

test('the summary splits the month over the units that carry it', function () {
    $type = RoomType::factory()->for($this->property)->create(['sell_unit' => 'room']);
    $first = Room::factory()->for($this->property)->for($type)->create();
    $second = Room::factory()->for($this->property)->for($type)->create();
    makePropertyCost($this->property, ['amount' => '100.00', 'recurrence' => 'once', 'starts_on' => '2026-09-15']);
    makePropertyCost($this->property, ['amount' => '30.00', 'recurrence' => 'once', 'starts_on' => '2026-09-16', 'scope' => 'chosen_units'], [$first]);

    $this->get("$this->url?month=2026-09")->assertInertia(fn (Assert $page) => $page
        ->where('summary.units.0.roomId', $first->id)
        ->where('summary.units.0.amount', '80.00')
        ->where('summary.units.1.roomId', $second->id)
        ->where('summary.units.1.amount', '50.00'));
});

test('a cost takes a built-in category or one the property added', function () {
    $this->property->customCostCategories()->create(['name' => 'Pool care']);
    statementProperty()->customCostCategories()->create(['name' => 'Lift service']);

    $this->post($this->url, propertyCostPayload(['category' => 'Pool care']))->assertSessionHasNoErrors();

    foreach (['', 'Lift service', 'pool care', 'Garden', ['utilities']] as $category) {
        $this->post($this->url, propertyCostPayload(['category' => $category]))->assertSessionHasErrors('category');
    }

    expect($this->property->propertyCosts()->sole()->category)->toBe('Pool care');

    $this->get("$this->url?month=2026-09")->assertInertia(fn (Assert $page) => $page
        ->where('canManageCategories', false)
        ->has('categories', 15)
        ->where('categories.13', ['value' => 'Pool care', 'label' => 'Pool care', 'hidden' => false])
        ->where('categories.14.value', 'other')
        ->where('summary.categories.0', ['category' => 'Pool care', 'label' => 'Pool care', 'amount' => '86.05']));
});

test('a cost is refused when its category went away after validation', function () {
    $refusal = app(CreatePropertyCost::class)($this->staff, $this->property, ['name' => 'Pool', 'category' => 'Pool care', 'amount' => '10.00', 'recurrence' => 'once',
        'starts_on' => '2026-09-01', 'ends_on' => null, 'scope' => 'all_units', 'allocation' => 'equally', 'notes' => null], []);

    expect($refusal)->toContain('Choose a category')->and($this->property->propertyCosts()->count())->toBe(0);
});

test('an issued statement keeps the property own category name', function () {
    BusinessDate::factory()->for($this->property)->create(['date' => '2026-10-03']);
    $owner = makeUnitOwner($this->property);
    makeOwnedRoom($this->property, $owner, 'A-1');
    makePropertyCost($this->property, ['name' => 'Pool chemicals', 'category' => 'Pool care', 'amount' => '40.00', 'recurrence' => 'once', 'starts_on' => '2026-09-01']);
    makePropertyCost($this->property, ['name' => 'Sundry', 'category' => 'other', 'amount' => '5.00', 'recurrence' => 'once', 'starts_on' => '2026-09-01']);

    $this->post(route('finance.owner-statements.issue', ['property' => $this->property, 'unitOwner' => $owner, 'month' => '2026-09']), ['revision' => 0])
        ->assertInertiaFlash('toast.type', 'success');
    $statement = OwnerStatement::query()->whereBelongsTo($owner)->sole();

    expect($statement->snapshot['lines'][0]['costs'][0]['category'])->toBe('Pool care')
        ->and(array_slice(StatementBreakdown::expenses($statement->snapshot['lines']), -2))
        ->toBe([['category' => 'Pool care', 'label' => 'Pool care', 'amount' => '40.00'], ['category' => 'other', 'label' => 'Other', 'amount' => '5.00']]);

    $this->get(route('finance.owner-statements.show', ['property' => $this->property, 'unitOwner' => $owner, 'month' => '2026-09']))->assertOk();
    $this->get(route('finance.owner-statements.pdf', ['property' => $this->property, 'unitOwner' => $owner, 'month' => '2026-09']))->assertOk();
});
