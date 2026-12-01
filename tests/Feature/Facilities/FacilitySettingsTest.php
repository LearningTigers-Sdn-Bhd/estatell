<?php

use App\Enums\FacilityBookedBy;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Enums\PermissionEnum;
use App\Enums\TransactionCategory;
use App\Features\Facilities;
use App\Models\ChargeItem;
use App\Models\Event;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\FacilitySession;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\User;
use App\Navigation\SettingsNavigation;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

/**
 * An owner of a property with the Facilities feature on.
 *
 * @return array{owner: User, property: Property}
 */
function facilitySetup(): array
{
    $owner = User::factory()->owner()->create();
    $property = $owner->property;
    PropertySetting::factory()->for($property)->create(['currency' => 'MYR']);
    Feature::for($property)->activate(Facilities::class);

    return ['owner' => $owner, 'property' => $property];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function facilityPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Riverside Hall',
        'booked_by' => 'item',
        'capacity' => '1',
        'charge_by_hand' => false,
        'default_amount' => '1500',
        'rate_basis' => 'day',
    ], $overrides);
}

test('owners add a facility with its own Facility charge item at the end of the list', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    Facility::factory()->for($property)->create(['position' => 4]);

    $response = $this->actingAs($owner)->post(route('settings.facilities.store', $property->code), facilityPayload())
        ->assertSessionHasNoErrors();

    $hall = Facility::query()->where('name', 'Riverside Hall')->sole();
    $response->assertRedirect(route('settings.facilities.show', [$property->code, $hall]));
    $chargeItem = $hall->chargeItem()->with('transactionCode')->sole();

    expect($hall->booked_by)->toBe(FacilityBookedBy::Item)
        ->and($hall->capacity)->toBe(1)
        ->and($hall->position)->toBe(5)
        ->and($chargeItem->name)->toBe('Riverside Hall')
        ->and($chargeItem->default_amount)->toBe('1500.00')
        ->and($chargeItem->auto_add)->toBeFalse()
        ->and($chargeItem->transactionCode->code)->toBe('RIVERSIDE_HALL')
        ->and($chargeItem->transactionCode->category)->toBe(TransactionCategory::Facility);
    expect(Activity::query()->where('event', 'facility.created')->count())->toBe(1);

    $this->get(route('settings.facilities.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/facilities/index')
            ->has('facilities', 2)
            ->where('facilities.1.name', 'Riverside Hall')
            ->where('facilities.1.amount', '1500.00'));
});

test('charge by hand clears the price of the same charge item and keeps its code and taxes', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create(['name' => 'Riverside Hall']);
    $tax = Tax::factory()->for($property)->create();
    $hall->chargeItem->transactionCode->applicableTaxes()->sync([$tax->id]);
    $code = $hall->chargeItem->transactionCode->code;

    $this->actingAs($owner)
        ->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['name' => 'River Hall', 'capacity' => '1', 'charge_by_hand' => true, 'default_amount' => '900']))
        ->assertSessionHasNoErrors();

    $chargeItem = ChargeItem::query()->with('transactionCode.applicableTaxes')->findOrFail($hall->charge_item_id);
    expect($hall->refresh()->name)->toBe('River Hall')
        ->and($chargeItem->name)->toBe('River Hall')
        ->and($chargeItem->default_amount)->toBeNull()
        ->and($chargeItem->transactionCode->code)->toBe($code)
        ->and($chargeItem->transactionCode->applicableTaxes->modelKeys())->toBe([$tax->id]);
    expect(Activity::query()->where('event', 'facility.updated')->sole()->properties['changed'])
        ->toEqualCanonicalizing(['name', 'default_amount']);
});

test('the Details tab changes the code of the charge item and refuses a code that is taken', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create(['name' => 'Riverside Hall']);
    $code = $hall->chargeItem->transactionCode->code;
    TransactionCode::factory()->for($property)->create(['code' => 'TAKEN']);
    $url = route('settings.facilities.update', [$property->code, $hall]);

    $this->actingAs($owner)->put($url, facilityPayload(['code' => 'taken']))->assertSessionHasErrors('code');

    expect($hall->chargeItem->transactionCode->refresh()->code)->toBe($code);

    $this->put($url, facilityPayload(['code' => 'river hall']))->assertSessionHasNoErrors();

    expect($hall->chargeItem->transactionCode->refresh()->code)->toBe('RIVER_HALL')
        ->and(Activity::query()->where('event', 'facility.updated')->sole()->properties['changed'])->toBe(['code']);
});

test('turning a facility off turns its charge item off, and a save without Active keeps the state', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create(['name' => 'Riverside Hall']);

    $this->actingAs($owner)
        ->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['active' => '0']))
        ->assertSessionHasNoErrors();

    expect($hall->refresh()->active)->toBeFalse()
        ->and($hall->chargeItem->refresh()->active)->toBeFalse();

    $this->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['capacity' => '120']));

    expect($hall->refresh()->active)->toBeFalse()->and($hall->capacity)->toBe(120);
});

test('a facility needs a free name and a rate unless it is charged by hand', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    Facility::factory()->for($property)->create(['name' => 'BBQ pit']);
    ChargeItem::factory()->for($property)->create(['name' => 'Kayak']);
    $this->actingAs($owner);

    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['name' => 'bbq PIT']))
        ->assertSessionHasErrors(['name' => 'Another activity or facility already uses this name.']);
    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['name' => 'kayak']))
        ->assertSessionHasErrors(['name' => 'A charge item already uses this name. Choose another name.']);
    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['default_amount' => '']))
        ->assertSessionHasErrors(['default_amount' => 'Enter a rate, or turn on Charge by hand.']);
    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['capacity' => '0', 'booked_by' => 'whole']))
        ->assertSessionHasErrors(['capacity', 'booked_by']);

    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['default_amount' => '', 'charge_by_hand' => true]))
        ->assertSessionHasNoErrors();
    expect(Facility::query()->where('name', 'Riverside Hall')->sole()->chargeItem->default_amount)->toBeNull();
});

test('the list shows available facilities first, and reorder orders only those', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    [$off, $first, $second] = Facility::factory()->for($property)->count(3)->sequence(['position' => 1], ['position' => 2], ['position' => 3])->create();
    $off->update(['active' => false]);
    $this->actingAs($owner);

    $this->get(route('settings.facilities.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page->where('facilities', fn ($rows) => collect($rows)->pluck('id')->all() === [$first->id, $second->id, $off->id]));

    $this->put(route('settings.facilities.reorder', $property->code), ['order' => [$second->id, $first->id]])
        ->assertSessionHasNoErrors();
    expect([$second->refresh()->position, $first->refresh()->position, $off->refresh()->position])->toBe([1, 2, 1]);

    $this->put(route('settings.facilities.reorder', $property->code), ['order' => [$off->id, $first->id, $second->id]])
        ->assertInertiaFlash('toast.type', 'error');
    expect($second->refresh()->position)->toBe(1);
});

test('owners add, change and delete sessions of a facility', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $walk = Facility::factory()->for($property)->byPerson()->create(['name' => 'Night Walk']);
    $this->actingAs($owner);

    $this->post(route('settings.activities.sessions.store', [$property->code, $walk]), ['starts_at' => '20:00', 'ends_at' => '22:00'])
        ->assertSessionHasNoErrors();
    $session = FacilitySession::query()->sole();
    expect($session->property_id)->toBe($property->id);

    $this->post(route('settings.activities.sessions.store', [$property->code, $walk]), ['starts_at' => '20:00', 'ends_at' => '22:00'])
        ->assertSessionHasErrors(['ends_at' => 'This facility already has a session at these times.']);
    $this->post(route('settings.activities.sessions.store', [$property->code, $walk]), ['starts_at' => '08:30', 'ends_at' => '06:30'])
        ->assertSessionHasErrors(['ends_at' => 'The session must end after it starts.']);

    $this->put(route('settings.activities.sessions.update', [$property->code, $walk, $session]), ['starts_at' => '06:30', 'ends_at' => '08:30'])
        ->assertSessionHasNoErrors();
    expect(substr($session->refresh()->starts_at, 0, 5))->toBe('06:30');

    $this->get(route('settings.activities.sessions.index', [$property->code, $walk]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/facilities/sessions')
            ->where('facility.name', 'Night Walk')
            ->where('sessions.0.startsAt', '06:30'));

    $this->delete(route('settings.activities.sessions.destroy', [$property->code, $walk, $session]))->assertSessionHasNoErrors();
    expect(FacilitySession::query()->count())->toBe(0);
    expect(Activity::query()->whereIn('event', ['facility_session.created', 'facility_session.updated', 'facility_session.deleted'])->count())->toBe(3);
});

test('a range adds back-to-back sessions, drops the time left over and skips sessions already added', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $bbq = Facility::factory()->for($property)->create(['name' => 'BBQ pit']);
    FacilitySession::factory()->for($bbq)->create(['property_id' => $property->id, 'starts_at' => '10:00', 'ends_at' => '12:00']);
    $this->actingAs($owner);

    $this->post(route('settings.facilities.sessions.store', [$property->code, $bbq]), ['starts_at' => '08:00', 'ends_at' => '15:00', 'length' => '120'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', '2 sessions added.');

    expect($bbq->sessions()->ordered()->get()->map(fn (FacilitySession $session): string => substr($session->starts_at, 0, 5).'–'.substr($session->ends_at, 0, 5))->all())
        ->toBe(['08:00–10:00', '10:00–12:00', '12:00–14:00'])
        ->and(Activity::query()->where('event', 'facility_session.created')->count())->toBe(2);
});

test('a range refuses a length that does not fit and sessions that all exist', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $bbq = Facility::factory()->for($property)->create(['name' => 'BBQ pit']);
    FacilitySession::factory()->for($bbq)->create(['property_id' => $property->id, 'starts_at' => '12:00', 'ends_at' => '13:00']);
    $this->actingAs($owner);

    $this->post(route('settings.facilities.sessions.store', [$property->code, $bbq]), ['starts_at' => '12:00', 'ends_at' => '13:00', 'length' => '120'])
        ->assertSessionHasErrors(['length' => 'A session this long does not fit between From and To.']);
    $this->post(route('settings.facilities.sessions.store', [$property->code, $bbq]), ['starts_at' => '12:00', 'ends_at' => '13:00', 'length' => '60'])
        ->assertSessionHasErrors(['ends_at' => 'This facility already has a session at these times.']);

    expect($bbq->sessions()->count())->toBe(1);
});

test('a facility booked by item takes sessions too', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $onsen = Facility::factory()->for($property)->create(['name' => 'Private onsen']);
    $this->actingAs($owner);

    $this->get(route('settings.facilities.sessions.index', [$property->code, $onsen]))->assertOk();
    $this->post(route('settings.facilities.sessions.store', [$property->code, $onsen]), ['starts_at' => '19:00', 'ends_at' => '20:00'])
        ->assertSessionHasNoErrors();

    expect($onsen->sessions()->count())->toBe(1);
});

test('Booked by cannot change while the facility has an upcoming booking', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $walk = Facility::factory()->for($property)->byPerson()->create(['name' => 'Night Walk']);
    $event = Event::factory()->withFolio()->create(['property_id' => $property->id, 'starts_on' => '2026-10-20', 'ends_on' => '2026-10-20']);
    $booking = FacilityBooking::factory()->create(['event_id' => $event->id, 'facility_id' => $walk->id, 'quantity' => 4]);
    $this->actingAs($owner);

    $this->put(route('settings.activities.update', [$property->code, $walk]), facilityPayload(['name' => 'Night Walk', 'booked_by' => 'item', 'rate_basis' => 'each']))
        ->assertInertiaFlash('toast.type', 'error');
    expect($walk->refresh()->booked_by)->toBe(FacilityBookedBy::Person)
        ->and(Activity::query()->where('event', 'facility.updated')->exists())->toBeFalse();

    $booking->update(['status' => FacilityBookingStatus::Cancelled]);

    $this->put(route('settings.activities.update', [$property->code, $walk]), facilityPayload(['name' => 'Night Walk', 'booked_by' => 'item', 'rate_basis' => 'each']))
        ->assertSessionHasNoErrors();
    expect($walk->refresh()->booked_by)->toBe(FacilityBookedBy::Item);
});

test('facility settings need the feature, settings.manage and the same property', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $other = Facility::factory()->create();
    $otherSession = FacilitySession::factory()->create();

    $this->actingAs($owner)->put(route('settings.facilities.update', [$property->code, $other]), facilityPayload())->assertNotFound();
    $this->get(route('settings.facilities.sessions.index', [$property->code, $otherSession->facility_id]))->assertNotFound();
    $this->get(route('settings.facilities.show', [$property->code, $other]))->assertNotFound();

    $clerk = User::factory()->for($property)->withPermissions([PermissionEnum::ReservationsView])->create();
    $this->actingAs($clerk)->get(route('settings.facilities.index', $property->code))->assertForbidden();

    Feature::for($property)->deactivate(Facilities::class);
    $this->actingAs($owner)->get(route('settings.facilities.index', $property->code))->assertNotFound();
});

test('the facility page saves its taxes with the details, and the Available switch keeps them', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create(['name' => 'Riverside Hall']);
    $sst = Tax::factory()->for($property)->create(['name' => 'SST']);
    $otherPropertyTax = Tax::factory()->create();
    $this->actingAs($owner);

    $this->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['capacity' => '1', 'tax_ids' => [$otherPropertyTax->id]]))
        ->assertSessionHasErrors('tax_ids.0');

    $this->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['capacity' => '1', 'tax_ids' => [$sst->id]]))
        ->assertSessionHasNoErrors();
    expect(Activity::query()->where('event', 'facility.updated')->sole()->properties['changed'])->toBe(['tax_ids']);

    $this->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['capacity' => '1', 'active' => '0']));
    expect($hall->chargeItem->transactionCode->applicableTaxes()->pluck('taxes.id')->all())->toBe([$sst->id]);

    $this->get(route('settings.facilities.show', [$property->code, $hall]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/facilities/show')
            ->where('facility.taxIds', [$sst->id])
            ->where('facility.taxNames', ['SST'])
            ->where('facility.active', false)
            ->has('taxes', 1));

    $this->put(route('settings.facilities.update', [$property->code, $hall]), facilityPayload(['capacity' => '1', 'tax_ids' => []]));
    expect($hall->chargeItem->transactionCode->applicableTaxes()->count())->toBe(0);
});

test('the charge item page sends a facility charge item to its facility page', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create();
    $this->actingAs($owner);

    $this->get(route('settings.charge-items.edit', [$property->code, $hall->charge_item_id]))
        ->assertRedirect(route('settings.facilities.show', [$property->code, $hall]));

    Feature::for($property)->deactivate(Facilities::class);
    $this->get(route('settings.charge-items.edit', [$property->code, $hall->charge_item_id]))
        ->assertOk();
});

test('Settings › Charge items leaves out facility charge items, and staff cannot pick the Facility category', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->create();
    $breakfast = ChargeItem::factory()->for($property)->create(['name' => 'Breakfast', 'position' => 1]);
    $laundry = ChargeItem::factory()->for($property)->create(['name' => 'Laundry', 'position' => 2]);
    $this->actingAs($owner);

    $this->get(route('settings.charge-items.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('chargeItems', fn ($items) => collect($items)->pluck('name')->sort()->values()->all() === ['Breakfast', 'Laundry'])
            ->where('categories', fn ($categories) => ! collect($categories)->contains('value', TransactionCategory::Facility->value)));

    // The list sends only the items it shows, so the reorder works without the facility's charge item.
    $this->put(route('settings.charge-items.reorder', $property->code), ['order' => [$laundry->id, $breakfast->id]])
        ->assertSessionHasNoErrors();
    expect($laundry->refresh()->position)->toBe(1)->and($breakfast->refresh()->position)->toBe(2);

    $this->post(route('settings.charge-items.store', $property->code), ['name' => 'Spa', 'code' => 'SPA', 'category' => TransactionCategory::Facility->value])
        ->assertSessionHasErrors('category');
    expect(ChargeItem::query()->where('name', 'Spa')->exists())->toBeFalse()
        ->and($hall->chargeItem->refresh()->active)->toBeTrue();
});

test('Settings › Activities lists only activities with their session times, and Settings › Facilities only facilities', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $safari = Facility::factory()->for($property)->byPerson()->create(['name' => 'River Safari']);
    FacilitySession::factory()->for($safari)->create(['property_id' => $property->id, 'starts_at' => '16:00', 'ends_at' => '18:00']);
    FacilitySession::factory()->for($safari)->create(['property_id' => $property->id, 'starts_at' => '06:00', 'ends_at' => '08:00']);
    $onsen = Facility::factory()->for($property)->byPerson()->facility()->create(['name' => 'Public onsen']);
    $this->actingAs($owner);

    $this->get(route('settings.activities.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/facilities/index')
            ->where('kind', 'activity')
            ->has('facilities', 1)
            ->where('facilities.0.name', 'River Safari')
            ->where('facilities.0.sessionTimes', ['06:00', '16:00']));

    $this->get(route('settings.facilities.index', $property->code))
        ->assertInertia(fn (Assert $page) => $page
            ->where('kind', 'facility')
            ->has('facilities', 1)
            ->where('facilities.0.name', 'Public onsen'));

    $titles = collect(app(SettingsNavigation::class)->groups($property, $owner))->flatMap->items->pluck('title')->all();
    expect($titles)->toContain('Activities', 'Facilities');
});

test('Add activity saves an activity and opens its page under Activities', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $this->actingAs($owner);

    $response = $this->post(route('settings.activities.store', $property->code), facilityPayload(['name' => 'River Safari', 'booked_by' => 'item', 'rate_basis' => 'day']))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'Activity added.');

    $safari = Facility::query()->where('name', 'River Safari')->sole();
    expect($safari->kind)->toBe(FacilityKind::Activity);
    $response->assertRedirect(route('settings.activities.show', [$property->code, $safari]));

    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['name' => 'Night Walk', 'booked_by' => 'person', 'rate_basis' => 'each']))
        ->assertSessionHasNoErrors();
    expect(Facility::query()->where('name', 'Night Walk')->sole()->kind)->toBe(FacilityKind::Facility);
});

test('each settings page is a 404 for the other kind', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $safari = Facility::factory()->for($property)->activity()->create(['name' => 'River Safari']);
    $hall = Facility::factory()->for($property)->facility()->create(['name' => 'Riverside Hall']);
    $session = FacilitySession::factory()->for($safari)->create(['property_id' => $property->id, 'starts_at' => '06:00', 'ends_at' => '08:00']);
    $this->actingAs($owner);

    $this->get(route('settings.facilities.show', [$property->code, $safari]))->assertNotFound();
    $this->put(route('settings.facilities.update', [$property->code, $safari]), facilityPayload(['name' => 'River Safari']))->assertNotFound();
    $this->get(route('settings.facilities.sessions.index', [$property->code, $safari]))->assertNotFound();
    $this->post(route('settings.facilities.sessions.store', [$property->code, $safari]), ['starts_at' => '09:00', 'ends_at' => '10:00'])->assertNotFound();
    $this->put(route('settings.facilities.sessions.update', [$property->code, $safari, $session]), ['starts_at' => '09:00', 'ends_at' => '10:00'])->assertNotFound();
    $this->delete(route('settings.facilities.sessions.destroy', [$property->code, $safari, $session]))->assertNotFound();
    $this->get(route('settings.activities.show', [$property->code, $hall]))->assertNotFound();

    $this->get(route('settings.activities.show', [$property->code, $safari]))->assertOk();
    $this->get(route('settings.activities.show', [$property->code, Facility::factory()->activity()->create()]))->assertNotFound();
    expect($session->refresh()->exists)->toBeTrue()
        ->and(Activity::query()->whereIn('event', ['facility.updated', 'facility_session.created', 'facility_session.updated', 'facility_session.deleted'])->exists())->toBeFalse();
});

test('reordering activities keeps the order of the facilities between them', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    [$safari, $hall, $walk, $bbq] = [
        Facility::factory()->for($property)->activity()->create(['position' => 1]),
        Facility::factory()->for($property)->facility()->create(['position' => 2]),
        Facility::factory()->for($property)->activity()->create(['position' => 3]),
        Facility::factory()->for($property)->facility()->create(['position' => 4]),
    ];
    $this->actingAs($owner);

    $this->put(route('settings.activities.reorder', $property->code), ['order' => [$walk->id, $safari->id]])
        ->assertSessionHasNoErrors();
    expect(Facility::query()->ordered()->pluck('id')->all())->toBe([$walk->id, $hall->id, $safari->id, $bbq->id]);

    $this->put(route('settings.activities.reorder', $property->code), ['order' => [$walk->id, $hall->id, $safari->id]])
        ->assertInertiaFlash('toast.message', 'The activities changed. Reload the page and try again.');
    expect(Facility::query()->ordered()->pluck('id')->all())->toBe([$walk->id, $hall->id, $safari->id, $bbq->id]);
});

test('the charge item page sends an activity charge item to its activity page', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $safari = Facility::factory()->for($property)->activity()->create();
    $this->actingAs($owner);

    $this->get(route('settings.charge-items.edit', [$property->code, $safari->charge_item_id]))
        ->assertRedirect(route('settings.activities.show', [$property->code, $safari]));
});

test('Settings › Activities needs the feature and settings.manage', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();

    $clerk = User::factory()->for($property)->withPermissions([PermissionEnum::ReservationsView])->create();
    $this->actingAs($clerk)->get(route('settings.activities.index', $property->code))->assertForbidden();

    Feature::for($property)->deactivate(Facilities::class);
    $this->actingAs($owner)->get(route('settings.activities.index', $property->code))->assertNotFound();
});

test('Move to Facilities moves an activity to the end of the Facilities list and opens its page there', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $hall = Facility::factory()->for($property)->facility()->create(['position' => 5]);
    $onsen = Facility::factory()->for($property)->byPerson()->create(['name' => 'Public onsen', 'position' => 1]);
    $this->actingAs($owner);

    $this->put(route('settings.activities.kind', [$property->code, $onsen]), ['kind' => 'facility'])
        ->assertRedirect(route('settings.facilities.show', [$property->code, $onsen]))
        ->assertInertiaFlash('toast.message', 'Public onsen moved to Facilities.');

    expect($onsen->refresh()->kind)->toBe(FacilityKind::Facility)
        ->and(Facility::query()->facilities()->ordered()->pluck('id')->all())->toBe([$hall->id, $onsen->id])
        ->and(Activity::query()->where('event', 'facility.kind_changed')->sole()->properties->only(['from', 'to'])->all())->toBe(['from' => 'activity', 'to' => 'facility']);
});

test('a facility with a live booking from today on cannot move, but past and cancelled bookings do not block', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $walk = Facility::factory()->for($property)->byPerson()->create(['name' => 'Night Walk']);
    $past = Event::factory()->withFolio()->create(['property_id' => $property->id, 'starts_on' => '2026-10-10', 'ends_on' => '2026-10-10']);
    FacilityBooking::factory()->create(['event_id' => $past->id, 'facility_id' => $walk->id, 'quantity' => 4]);
    $today = Event::factory()->withFolio()->create(['property_id' => $property->id, 'starts_on' => '2026-10-14', 'ends_on' => '2026-10-14']);
    $booking = FacilityBooking::factory()->tentative()->create(['event_id' => $today->id, 'facility_id' => $walk->id, 'quantity' => 4]);
    $this->actingAs($owner);

    $this->put(route('settings.activities.kind', [$property->code, $walk]), ['kind' => 'facility'])
        ->assertInertiaFlash('toast.message', 'Cancel or move its bookings first.');
    expect($walk->refresh()->kind)->toBe(FacilityKind::Activity)
        ->and(Activity::query()->where('event', 'facility.kind_changed')->exists())->toBeFalse();

    $booking->update(['status' => FacilityBookingStatus::Cancelled]);
    $this->put(route('settings.activities.kind', [$property->code, $walk]), ['kind' => 'facility'])
        ->assertRedirect(route('settings.facilities.show', [$property->code, $walk]));
    expect($walk->refresh()->kind)->toBe(FacilityKind::Facility);
});

test('the move refuses the other page, the same kind and another property', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $safari = Facility::factory()->for($property)->activity()->create();
    $this->actingAs($owner);

    $this->put(route('settings.facilities.kind', [$property->code, $safari]), ['kind' => 'activity'])->assertNotFound();
    $this->put(route('settings.activities.kind', [$property->code, $safari]), ['kind' => 'activity'])->assertSessionHasErrors('kind');
    $this->put(route('settings.activities.kind', [$property->code, Facility::factory()->activity()->create()]), ['kind' => 'facility'])->assertNotFound();

    expect($safari->refresh()->kind)->toBe(FacilityKind::Activity)
        ->and(Activity::query()->where('event', 'facility.kind_changed')->exists())->toBeFalse();
});

test('Add activity saves Needs a guide and Needs a boat, and Add facility ignores them', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $this->actingAs($owner);

    $this->post(route('settings.activities.store', $property->code), facilityPayload(['name' => 'River Safari', 'booked_by' => 'person', 'rate_basis' => 'each', 'needs_guide' => true, 'needs_boat' => false]))
        ->assertSessionHasNoErrors();
    $this->post(route('settings.facilities.store', $property->code), facilityPayload(['needs_guide' => true, 'needs_boat' => true]))
        ->assertSessionHasNoErrors();

    $safari = Facility::query()->where('name', 'River Safari')->sole();
    $hall = Facility::query()->where('name', 'Riverside Hall')->sole();
    expect([$safari->needs_guide, $safari->needs_boat])->toBe([true, false])
        ->and([$hall->needs_guide, $hall->needs_boat])->toBe([false, false]);

    $this->get(route('settings.activities.show', [$property->code, $safari]))
        ->assertInertia(fn (Assert $page) => $page->where('facility.needsGuide', true)->where('facility.needsBoat', false));
});

test('an activity saves its crew needs on the Details tab, the Available switch keeps them, and a facility keeps its own', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $safari = Facility::factory()->for($property)->byPerson()->activity()->create(['name' => 'River Safari', 'needs_guide' => true]);
    $onsen = Facility::factory()->for($property)->byPerson()->facility()->create(['name' => 'Public onsen', 'needs_boat' => true]);
    $this->actingAs($owner);
    $activityPayload = fn (array $overrides) => facilityPayload(['name' => 'River Safari', 'booked_by' => 'person', 'capacity' => '20', 'rate_basis' => 'each', ...$overrides]);

    $this->put(route('settings.activities.update', [$property->code, $safari]), $activityPayload(['needs_guide' => false, 'needs_boat' => true]))
        ->assertSessionHasNoErrors();
    expect([$safari->refresh()->needs_guide, $safari->needs_boat])->toBe([false, true])
        ->and(Activity::query()->where('event', 'facility.updated')->sole()->properties['changed'])->toBe(['needs_guide', 'needs_boat']);

    $this->put(route('settings.activities.update', [$property->code, $safari]), $activityPayload(['active' => '0']))
        ->assertSessionHasNoErrors();
    expect([$safari->refresh()->needs_guide, $safari->needs_boat])->toBe([false, true]);

    $this->put(route('settings.facilities.update', [$property->code, $onsen]), facilityPayload(['name' => 'Public onsen', 'booked_by' => 'person', 'capacity' => '25', 'rate_basis' => 'each', 'needs_guide' => true, 'needs_boat' => false]))
        ->assertSessionHasNoErrors();
    expect([$onsen->refresh()->needs_guide, $onsen->needs_boat])->toBe([false, true]);
});

test('needs_guide and needs_boat must be true or false', function () {
    ['owner' => $owner, 'property' => $property] = facilitySetup();
    $this->actingAs($owner);

    $this->post(route('settings.activities.store', $property->code), facilityPayload(['needs_guide' => 'often', 'needs_boat' => 'yes please']))
        ->assertSessionHasErrors(['needs_guide', 'needs_boat']);
});
