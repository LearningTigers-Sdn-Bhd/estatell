<?php

use App\Enums\BillingMode;
use App\Enums\DefaultRoleEnum;
use App\Enums\ReservationStatus;
use App\Enums\SystemTransactionCode;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\FolioRoutingRule;
use App\Models\Guest;
use App\Models\GuestIdentityDocument;
use App\Models\Payment;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitChild;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Reservations\BookingSummary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * @return array{0: User, 1: Property}
 */
function pageOwner(DefaultRoleEnum $role = DefaultRoleEnum::Owner): array
{
    $user = User::factory()->withRole($role)->create();
    PropertySetting::factory()->for($user->property)->create();

    return [$user, $user->property];
}

/**
 * A staff user whose only role holds the given permissions.
 *
 * @param  list<string>  $permissions
 * @return array{0: User, 1: Property}
 */
function pageStaffWith(array $permissions): array
{
    $user = User::factory()->withPermissions($permissions)->create();
    $property = $user->property;
    PropertySetting::factory()->for($property)->create();

    return [$user, $property];
}

/**
 * @param  array<string, mixed>  $attributes
 */
function pageReservation(Property $property, array $attributes = []): Reservation
{
    return Reservation::factory()->create(['property_id' => $property->id, ...$attributes]);
}

/**
 * A unit with nights priced at 100.00, from 2026-10-12 for three nights unless the attributes say otherwise.
 *
 * @param  array<string, mixed>  $attributes
 */
function pageUnit(Reservation $reservation, array $attributes = []): ReservationUnit
{
    return ReservationUnit::factory()->for($reservation)->withNights()->create([
        'arrival_date' => '2026-10-12',
        'departure_date' => '2026-10-15',
        ...$attributes,
    ]);
}

function pageUrl(Property $property, Reservation $reservation, string $route = 'reservations.show', array $query = []): string
{
    return route($route, ['property' => $property->code, 'reservation' => $reservation->id, ...$query]);
}

test('the reservation page and its tabs are open to reservations.view roles only', function (DefaultRoleEnum $role, int $status) {
    [$user, $property] = pageOwner($role);
    $reservation = pageReservation($property);
    pageUnit($reservation);

    foreach (['reservations.show', 'reservations.guests', 'reservations.add-ons', 'reservations.emails', 'reservations.activity'] as $route) {
        $this->actingAs($user)->get(pageUrl($property, $reservation, $route))->assertStatus($status);
    }
})->with([
    [DefaultRoleEnum::Owner, 200],
    [DefaultRoleEnum::Manager, 200],
    [DefaultRoleEnum::FrontDesk, 200],
    [DefaultRoleEnum::Finance, 200],
    [DefaultRoleEnum::Housekeeping, 403],
]);

test('another property\'s reservation or code returns 404', function () {
    [$user, $property] = pageOwner();
    $foreign = pageReservation(Property::factory()->create());

    foreach (['reservations.show', 'reservations.guests', 'reservations.add-ons', 'reservations.emails', 'reservations.activity'] as $route) {
        $this->actingAs($user)->get(pageUrl($property, $foreign, $route))->assertNotFound();
        $this->get(pageUrl($foreign->property, $foreign, $route))->assertNotFound();
    }
});

test('the header and summary carry the reservation figures from units that hold inventory', function () {
    [$user, $property] = pageOwner();
    $booker = Guest::factory()->vip()->create(['property_id' => $property->id, 'full_name' => 'Tan Wei Ming', 'phone' => '+60123456789', 'email' => 'tan@example.com']);
    $reservation = pageReservation($property, ['group_name' => 'Tan trip', 'booker_guest_id' => $booker->id, 'billing_mode' => BillingMode::EachPays, 'external_reference' => 'OTA-1', 'created_at' => '2026-10-01 17:30:00']);
    pageUnit($reservation);
    pageUnit($reservation, ['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-17']);
    pageUnit($reservation, ['status' => 'cancelled', 'arrival_date' => '2026-10-01', 'departure_date' => '2026-10-02']);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->component('reservations/show')
        ->where('tab', 'units')
        ->where('currency.code', 'MYR')
        ->where('reservation.reference', $reservation->reference)
        ->where('reservation.title', 'Tan trip')
        ->where('reservation.isGroup', true)
        ->where('reservation.status.label', 'Confirmed')
        ->where('reservation.firstArrival', '2026-10-12')
        ->where('reservation.lastDeparture', '2026-10-17')
        ->where('reservation.unitCount', 2)
        ->where('reservation.roomNights', 7)
        ->where('reservation.stayTotal', '700.00')
        ->where('reservation.billingMode', 'each_pays')
        ->where('reservation.externalReference', 'OTA-1')
        ->where('reservation.shortCode', $reservation->short_code)
        ->where('reservation.createdBy', $reservation->creator->name)
        ->where('reservation.bookedOn', '2026-10-02')
        ->where('reservation.booker.name', 'Tan Wei Ming')
        ->where('reservation.booker.isVip', true)
        ->where('reservation.booker.id', $booker->id)
        ->where('reservation.booker.phone', '+60123456789')
        ->has('units', 3)
        ->where('units.2.status.label', 'Cancelled'));
});

test('a single unit reservation is not a group and a cancelled one still shows its dates', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property, ['status' => ReservationStatus::Cancelled]);
    pageUnit($reservation, ['status' => 'cancelled']);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('reservation.isGroup', false)
        ->where('reservation.isClosed', true)
        ->where('reservation.firstArrival', '2026-10-12')
        ->where('reservation.stayTotal', '0.00')
        ->where('reservation.title', $reservation->booker->full_name));
});

test('each tab sends only its own data', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id]);
    activity()->performedOn($reservation)->event('reservation.created')->withProperties(['units' => 1])->log('Reservation created');
    $tabs = [
        'reservations.show' => ['unit'],
        'reservations.guests' => ['guests'],
        'reservations.add-ons' => ['addOns'],
        'reservations.emails' => ['guestEmails'],
        'reservations.activity' => ['activity'],
    ];
    $all = ['unit', 'guests', 'addOns', 'guestEmails', 'activity'];

    foreach ($tabs as $route => $own) {
        $this->actingAs($user)->get(pageUrl($property, $reservation, $route))->assertInertia(function (Assert $page) use ($own, $all): void {
            foreach ($all as $prop) {
                in_array($prop, $own, true) ? $page->has($prop) : $page->missing($prop);
            }

            $page->has('reservation')->has('units');
        });
    }
});

test('the unit panel follows ?unit= and falls back to the first unit', function (?string $query, string $expected) {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $first = pageUnit($reservation);
    $second = pageUnit($reservation);
    $foreign = pageUnit(pageReservation($property));
    $ids = ['first' => $first->id, 'second' => $second->id, 'foreign' => $foreign->id];

    $url = pageUrl($property, $reservation, 'reservations.show', $query === null ? [] : ['unit' => $ids[$query] ?? $query]);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page->where('unit.id', $ids[$expected]));
})->with([
    'none' => [null, 'first'],
    'second' => ['second', 'second'],
    'another reservation\'s unit' => ['foreign', 'first'],
    'unknown id' => ['999999', 'first'],
    'not a number' => ['abc', 'first'],
]);

test('the unit panel shows the plan, guests, child ages, rooms, nights and primary guest', function () {
    [$user, $property] = pageOwner();
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe King']);
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '101']);
    $other = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '102']);
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation, ['room_type_id' => $roomType->id, 'adults' => 2, 'children' => 2]);
    ReservationUnitChild::factory()->create(['reservation_unit_id' => $unit->id, 'age' => 9]);
    ReservationUnitChild::factory()->create(['reservation_unit_id' => $unit->id, 'age' => 4]);
    $primary = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Ahmad Faiz']);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $primary->id]);
    $nights = $unit->nights()->orderBy('date')->get();
    $nights[0]->update(['room_id' => $room->id]);
    $nights[1]->update(['room_id' => $room->id]);
    $nights[2]->update(['room_id' => $other->id, 'override_amount' => '90.00', 'amount' => '90.00']);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('unit.roomType', 'Deluxe King')
        ->where('unit.ratePlan', $unit->ratePlan->name)
        ->where('unit.nightCount', 3)
        ->where('unit.adults', 2)
        ->where('unit.childAges', [4, 9])
        ->where('unit.assigned', ['101', '102'])
        ->where('unit.allNightsAssigned', true)
        ->where('unit.primaryGuest', 'Ahmad Faiz')
        ->where('unit.primaryGuestId', $primary->id)
        ->where('unit.total', '290.00')
        ->where('unit.nights.0.date', '2026-10-12')
        ->where('unit.nights.0.assigned', '101')
        ->where('unit.nights.2.assigned', '102')
        ->where('unit.nights.2.isOverridden', true)
        ->where('unit.nights.0.isOverridden', false)
        ->where('units.0.label', 'Deluxe King · 101')
        ->where('units.0.primaryGuest', 'Ahmad Faiz'));
});

test('the unit list shows the primary guest and booked occupancy of each unit', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $withGuests = pageUnit($reservation, ['adults' => 2, 'children' => 1]);
    pageUnit($reservation, ['adults' => 1, 'children' => 0]);
    UnitGuest::factory()->create(['reservation_unit_id' => $withGuests->id, 'guest_id' => Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Second Guest'])->id]);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $withGuests->id, 'guest_id' => Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Ahmad Faiz'])->id]);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('units.0.primaryGuest', 'Ahmad Faiz')
        ->where('units.0.occupancy', '2 adults · 1 child')
        ->where('units.1.occupancy', '1 adult')
        ->where('units.1.primaryGuest', null));
});

test('a unit with no room shows a dash and no assigned rooms', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    pageUnit($reservation);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('unit.assigned', [])
        ->where('unit.allNightsAssigned', false)
        ->where('unit.primaryGuest', null)
        ->where('units.0.assigned', null)
        ->where('units.0.primaryGuest', null)
        ->where('autoAssignRooms', false));
});

test('the price override reason and who set it come from the log of the unit that was added', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $overridden = pageUnit($reservation);
    $noReason = pageUnit($reservation);
    $plain = pageUnit($reservation);
    $actor = User::factory()->create(['name' => 'Aina']);
    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.unit_added')->withProperties([
        'reservation_unit_id' => $overridden->id,
        'override_total' => '240.00',
        'override_reason' => 'Corporate rate',
    ])->log('Unit added to reservation');
    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.unit_added')->withProperties([
        'reservation_unit_id' => $noReason->id,
        'override_total' => '200.00',
        'override_reason' => null,
    ])->log('Unit added to reservation');
    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.unit_added')->withProperties(['reservation_unit_id' => $plain->id])->log('Unit added to reservation');

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.show', ['unit' => $overridden->id]))
        ->assertInertia(fn (Assert $page) => $page->where('unit.hasPriceOverride', true)->where('unit.priceOverrideReason', 'Corporate rate')->where('unit.priceOverrideBy', 'Aina'));
    $this->get(pageUrl($property, $reservation, 'reservations.show', ['unit' => $noReason->id]))
        ->assertInertia(fn (Assert $page) => $page->where('unit.hasPriceOverride', true)->where('unit.priceOverrideReason', null)->where('unit.priceOverrideBy', 'Aina'));
    $this->get(pageUrl($property, $reservation, 'reservations.show', ['unit' => $plain->id]))
        ->assertInertia(fn (Assert $page) => $page->where('unit.hasPriceOverride', false)->where('unit.priceOverrideReason', null)->where('unit.priceOverrideBy', null));
});

test('a blank price override reason is sent as no reason', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    activity()->performedOn($reservation)->event('reservation.unit_added')->withProperties([
        'reservation_unit_id' => $unit->id,
        'override_total' => '684.00',
        'override_reason' => '  ',
    ])->log('Unit added to reservation');

    $this->actingAs($user)->get(pageUrl($property, $reservation))
        ->assertInertia(fn (Assert $page) => $page->where('unit.hasPriceOverride', true)->where('unit.priceOverrideReason', null));
});

test('the All view rows carry each unit with its guests, stay, plan and room total', function () {
    [$user, $property] = pageOwner();
    $roomType = RoomType::factory()->for($property)->create(['name' => 'Deluxe Twin']);
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => 'F1']);
    $reservation = pageReservation($property);
    $first = pageUnit($reservation, ['room_type_id' => $roomType->id, 'adults' => 2, 'children' => 1]);
    UnitNight::query()->where('reservation_unit_id', $first->id)->update(['room_id' => $room->id]);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $first->id, 'guest_id' => Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Huang Shuidi'])->id]);
    $mixed = pageUnit($reservation, ['room_type_id' => $roomType->id, 'arrival_date' => '2026-10-13', 'departure_date' => '2026-10-15']);
    $otherPlan = RatePlan::factory()->for($property)->create();
    $mixed->nights()->orderBy('date')->first()->update(['rate_plan_id' => $otherPlan->id, 'override_amount' => '84.00', 'amount' => '84.00']);
    pageUnit($reservation, ['room_type_id' => $roomType->id, 'status' => 'cancelled']);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->has('unitRows', 3)
        ->where('canChangePrice', true)
        ->where('unitRows.0.id', $first->id)
        ->where('unitRows.0.roomType', 'Deluxe Twin')
        ->where('unitRows.0.assigned', 'F1')
        ->where('unitRows.0.primaryGuest', 'Huang Shuidi')
        ->where('unitRows.0.adults', 2)
        ->where('unitRows.0.children', 1)
        ->where('unitRows.0.arrival', '2026-10-12')
        ->where('unitRows.0.departure', '2026-10-15')
        ->where('unitRows.0.nightCount', 3)
        ->where('unitRows.0.ratePlan', $first->ratePlan->name)
        ->where('unitRows.0.total', '300.00')
        ->where('unitRows.0.status.label', 'Confirmed')
        ->where('unitRows.1.nightCount', 2)
        ->where('unitRows.1.ratePlan', 'Several plans')
        ->where('unitRows.1.total', '184.00')
        ->where('unitRows.1.primaryGuest', null)
        ->where('unitRows.2.status.label', 'Cancelled'));
});

test('the All view Change price button follows the change price permission', function () {
    [$user, $property] = pageStaffWith(['reservations.view']);
    $reservation = pageReservation($property);
    pageUnit($reservation);
    pageUnit($reservation);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->has('unitRows', 2)
        ->where('canChangePrice', false)
        ->where('canManage', false));
});

test('the guest rows show the booker, unit guests with roles, and units without a guest', function () {
    [$user, $property] = pageOwner();
    $booker = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Tan Wei Ming', 'phone' => '+60111111111']);
    $reservation = pageReservation($property, ['booker_guest_id' => $booker->id]);
    $first = pageUnit($reservation);
    $second = pageUnit($reservation);
    pageUnit($reservation);
    $cancelled = pageUnit($reservation, ['status' => 'cancelled']);
    $other = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Ahmad Faiz']);
    UnitGuest::factory()->create(['reservation_unit_id' => $first->id, 'guest_id' => $other->id]);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $first->id, 'guest_id' => $booker->id]);

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.guests'))->assertInertia(fn (Assert $page) => $page
        ->has('guests', 5)
        ->where('guests.0.name', 'Tan Wei Ming')
        ->where('guests.0.roles', ['Booker', 'Primary'])
        ->where('guests.0.unitId', $first->id)
        ->where('guests.0.phone', '+60111111111')
        ->where('guests.0.guest.id', $booker->id)
        ->where('guests.0.guest.profile.city', $booker->city)
        ->where('canManageGuests', true)
        ->has('countries')
        ->where('guests.1.name', 'Ahmad Faiz')
        ->where('guests.1.roles', [])
        ->where('guests.2.name', null)
        ->where('guests.2.unitId', $second->id)
        ->where('guests.2.guest', null)
        ->where('guests.4.unitId', $cancelled->id)
        ->where('guests.4.unitStatus.label', 'Cancelled'));
});

test('a booker who does not stay is listed first with no unit', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id]);

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.guests'))->assertInertia(fn (Assert $page) => $page
        ->has('guests', 2)
        ->where('guests.0.name', $reservation->booker->full_name)
        ->where('guests.0.unitId', null)
        ->where('guests.0.roles', ['Booker'])
        ->where('guests.1.roles', ['Primary']));
});

test('the add-on rows are grouped by unit and ordered by service date', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $first = pageUnit($reservation);
    $second = pageUnit($reservation);
    $late = UnitAddOn::factory()->create(['reservation_unit_id' => $second->id, 'quantity' => 3, 'unit_amount' => '12.50', 'service_date' => '2026-10-14']);
    $early = UnitAddOn::factory()->create(['reservation_unit_id' => $first->id, 'quantity' => 2, 'unit_amount' => '50.00', 'service_date' => '2026-10-13']);
    $earlier = UnitAddOn::factory()->create(['reservation_unit_id' => $first->id, 'service_date' => '2026-10-12']);
    UnitAddOn::factory()->create(['reservation_unit_id' => pageUnit(pageReservation($property))->id]);

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.add-ons'))->assertInertia(fn (Assert $page) => $page
        ->has('addOns', 3)
        ->where('addOns.0.id', $earlier->id)
        ->where('addOns.1.id', $early->id)
        ->where('addOns.1.total', '100.00')
        ->where('addOns.1.chargeItem', $early->chargeItem->name)
        ->where('addOns.2.id', $late->id)
        ->where('addOns.2.total', '37.50')
        ->where('addOns.2.unitId', $second->id)
        ->where('addOns.2.unitLabel', $second->roomType->name.' · Not assigned'));
});

test('the activity tab lists entries newest first, 25 to a page, in readable words', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    $roomType = $unit->roomType;
    $actor = User::factory()->create(['name' => 'Aina']);
    $guest = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Ahmad Faiz']);

    foreach (range(1, 27) as $number) {
        activity()->performedOn($reservation)->event('reservation.created')->withProperties(['units' => $number])->log('Reservation created');
    }

    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.unit_added')->withProperties([
        'reservation_unit_id' => $unit->id,
        'room_type_id' => $roomType->id,
        'arrival_date' => '2026-10-12',
        'departure_date' => '2026-10-15',
        'override_total' => '240.00',
        'override_reason' => 'Corporate rate',
    ])->log('Unit added to reservation');
    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.group_updated')->withProperties([
        'old' => ['group_name' => null, 'billing_mode' => 'master_pays'],
        'new' => ['group_name' => 'Tan trip', 'billing_mode' => 'each_pays'],
    ])->log('Reservation group updated');
    activity()->performedOn($reservation)->causedBy($actor)->event('reservation.guest_attached')->withProperties(['guest_id' => $guest->id])->log('Guest attached to unit');
    activity()->performedOn(pageReservation($property))->event('reservation.created')->log('Another reservation');

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.activity'))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 25)
        ->where('activity.meta.total', 30)
        ->where('activity.data.0.text', 'Ahmad Faiz added to a unit')
        ->where('activity.data.0.causerName', 'Aina')
        ->where('activity.data.0.kind', 'reservation.guest_attached')
        ->where('activity.data.1.text', 'Group updated: group name none → Tan trip, billing Master folio pays → Each unit pays')
        ->where('activity.data.2.text', "Unit added: {$roomType->name}, 2026-10-12 to 2026-10-15")
        ->where('activity.data.2.reason', 'Price override to 240.00: Corporate rate')
        ->where('activity.data.3.text', 'Reservation created with 27 units')
        ->where('activity.data.3.causerName', null)
        ->where('activity.meta.next_page_url', fn (string $url): bool => str_contains($url, 'page=2')));

    $this->get(pageUrl($property, $reservation, 'reservations.activity', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
        ->has('activity.data', 5)
        ->where('activity.data.4.text', 'Reservation created with 1 units'));
});

test('the activity tab sends entry times in the property time zone', function () {
    [$user, $property] = pageOwner();
    $property->settings->update(['time_zone' => 'Asia/Kuala_Lumpur']);
    $reservation = pageReservation($property);
    pageUnit($reservation);
    activity()->performedOn($reservation)->event('reservation.created')->log('Reservation created');

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.activity'))->assertInertia(fn (Assert $page) => $page
        ->where('activity.data.0.createdAt', '2026-10-10T20:00:00+08:00'));
});

test('an entry the page does not know is shown by its description', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    pageUnit($reservation);
    activity()->performedOn($reservation)->event('reservation.something_new')->log('Something new happened');

    $this->actingAs($user)->get(pageUrl($property, $reservation, 'reservations.activity'))
        ->assertInertia(fn (Assert $page) => $page->where('activity.data.0.text', 'Something new happened'));
});

test('staff without guests.view see names and flags but no contact details or guest links', function () {
    [$staff, $property] = pageStaffWith(['reservations.view']);
    $booker = Guest::factory()->vip()->create(['property_id' => $property->id, 'full_name' => 'Tan Wei Ming', 'phone' => '+60123456789', 'email' => 'tan@example.com']);
    $reservation = pageReservation($property, ['booker_guest_id' => $booker->id]);
    $unit = pageUnit($reservation);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $booker->id]);

    $this->actingAs($staff)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('canViewGuest', false)
        ->where('reservation.booker.name', 'Tan Wei Ming')
        ->where('reservation.booker.isVip', true)
        ->where('reservation.booker.id', null)
        ->where('reservation.booker.phone', null)
        ->where('reservation.booker.email', null)
        ->where('unit.primaryGuest', 'Tan Wei Ming')
        ->where('unit.primaryGuestId', null));
    $this->get(pageUrl($property, $reservation, 'reservations.guests'))->assertInertia(fn (Assert $page) => $page
        ->where('guests.0.name', 'Tan Wei Ming')
        ->where('guests.0.guestId', null)
        ->where('guests.0.phone', null));
    $this->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.bookerName', 'Tan Wei Ming')
        ->where('reservations.data.0.bookerId', null));
});

test('staff with guests.view get the contact details and guest links', function () {
    [$staff, $property] = pageStaffWith(['reservations.view', 'guests.view']);
    $booker = Guest::factory()->create(['property_id' => $property->id, 'phone' => '+60123456789', 'email' => 'tan@example.com']);
    $reservation = pageReservation($property, ['booker_guest_id' => $booker->id]);
    pageUnit($reservation);

    $this->actingAs($staff)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('canViewGuest', true)
        ->where('reservation.booker.id', $booker->id)
        ->where('reservation.booker.phone', '+60123456789')
        ->where('reservation.booker.email', 'tan@example.com'));
    $this->get(route('reservations.index', $property->code))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.bookerId', $booker->id));
});

test('the page needs a constant number of queries however many units it has', function () {
    [$user, $property] = pageOwner();
    $roomType = RoomType::factory()->for($property)->create();

    $queries = function (int $units, string $route) use ($user, $property, $roomType): int {
        $reservation = pageReservation($property);

        foreach (range(1, $units) as $ignored) {
            $unit = pageUnit($reservation, ['room_type_id' => $roomType->id]);
            UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['room_id' => Room::factory()->for($property)->create(['room_type_id' => $roomType->id])->id]);
            UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id]);
            UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id]);
            activity()->performedOn($reservation)->event('reservation.add_on_added')->withProperties(['charge_item_id' => 1])->log('x');
        }

        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->actingAs($user)->get(pageUrl($property, $reservation, $route))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        Model::preventLazyLoading(false);

        return $count;
    };

    test()->actingAs($user)->get(pageUrl($property, pageReservation($property)))->assertOk();

    foreach (['reservations.show', 'reservations.guests', 'reservations.add-ons', 'reservations.emails', 'reservations.activity'] as $route) {
        $few = $queries(2, $route);
        $many = $queries(7, $route);

        expect($many)->toBe($few, "queries on {$route}")->and($many)->toBeLessThanOrEqual(75); // 1 for the plans of the rooms (whether one is a package, for Update price parts), 4 more for the night amounts with tax (`UnitStayAmountsQuote`, Units tab only; one is the price parts of the nights), 1 for the logo of the booking source, 2 for the notes of the rooms (the open unit and the All view), 1 for the package link (`ReservationPackage`), 1 for whether the guest was sent an email (the Emails tab, `SentGuestEmails`), 1 for the Finance menu's Payouts check (`PropertyPayouts::isShown`, on every staff page since the rail), 3 for property access (the user's active memberships, and their roles and permissions at this property, loaded fresh each request), 26 for the page, 2 for the remarks and whether the property has market segments, 22 more for the summary card (`BookingSummary`, one for its own settings row, which also gives the print menu its title), 2 for the booking source, 3 for the All view rows (`ReservationUnitRows`, Units tab only; two more with Boats on), 2 for the open unit's tax waivers and the Taxes paid elsewhere form, 1 for a tax that can be paid elsewhere (`canWaiveTax`), 1 for the Test booking badge (`TestBookings`), up to 3 for the confirmation letter languages (the room type letter, the default letter and its languages; this property has no letter, so 1)
    }
});

test('the page carries the notes of the booking', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property, ['notes' => 'Needs a cot.']);
    pageUnit($reservation);

    test()->actingAs($user)
        ->get(pageUrl($property, $reservation))
        ->assertInertia(fn (Assert $page) => $page->where('reservation.notes', 'Needs a cot.'));

    $plain = pageReservation($property);
    pageUnit($plain);

    test()->get(pageUrl($property, $plain))->assertInertia(fn (Assert $page) => $page->where('reservation.notes', null));
});

test('an add-on says where it is billed: posted folio, routed folio or nothing', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    $unitFolio = Folio::factory()->forUnit($unit)->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $line = FolioLine::factory()->create(['folio_id' => $unitFolio->id, 'posting_date' => '2026-10-10']);
    $posted = UnitAddOn::factory()->posted($line)->create(['reservation_unit_id' => $unit->id, 'service_date' => '2026-10-10']);
    $plain = UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'service_date' => '2026-10-11']);

    $url = pageUrl($property, $reservation, 'reservations.add-ons');
    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('addOns.0.id', $posted->id)
        ->where('addOns.0.posted', true)
        ->where('addOns.0.folioId', $unitFolio->id)
        ->where('addOns.0.postedOn', '2026-10-10')
        ->where('addOns.0.folioLabel', fn ($label) => str_starts_with($label, 'Unit '))
        ->where('addOns.0.routedTo', null)
        ->where('addOns.1.id', $plain->id)
        ->where('addOns.1.posted', false)
        ->where('addOns.1.folioId', null)
        ->where('addOns.1.routedTo', null));

    $master = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    FolioRoutingRule::factory()->toFolio($master)->create(['reservation_id' => $reservation->id]);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('addOns.0.routedTo', null)
        ->where('addOns.1.routedTo', fn ($label) => str_starts_with($label, 'Master')));
});

test('the add-ons tab reads in the same number of queries for any number of add-ons', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    $master = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    FolioRoutingRule::factory()->toFolio($master)->create(['reservation_id' => $reservation->id]);
    $url = pageUrl($property, $reservation, 'reservations.add-ons');
    $count = function () use ($user, $url): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get($url)->assertOk();

        return count(DB::getQueryLog());
    };

    UnitAddOn::factory()->count(2)->create(['reservation_unit_id' => $unit->id]);
    $this->actingAs($user)->get($url)->assertOk();
    $few = $count();
    UnitAddOn::factory()->count(6)->create(['reservation_unit_id' => $unit->id]);
    $many = $count();

    expect($many)->toBe($few);
});

test('Check out all is offered for two or more units when one is checked in or holds money', function () {
    [$user, $property] = pageOwner();
    $single = pageReservation($property);
    ReservationUnit::factory()->for($single)->withNights()->checkedIn()->create(['arrival_date' => '2026-10-09', 'departure_date' => '2026-10-12']);
    $quiet = pageReservation($property);
    pageUnit($quiet);
    pageUnit($quiet);
    $group = pageReservation($property);
    ReservationUnit::factory()->for($group)->withNights()->checkedIn()->create(['arrival_date' => '2026-10-09', 'departure_date' => '2026-10-12']);
    pageUnit($group);

    foreach ([[$single, false], [$quiet, false], [$group, true]] as [$reservation, $expected]) {
        $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page->where('canCheckOutAll', $expected));
    }

    [$staff] = pageStaffWith(['reservations.view']);
    $this->actingAs($staff)->get(pageUrl($staff->property, pageReservation($staff->property)))->assertInertia(fn (Assert $page) => $page->where('canCheckOutAll', false));
});

test('Print receipts sends every payment that is not a refund, only with payment.record', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $folio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $first = Payment::factory()->create(['folio_id' => $folio->id]);
    $second = Payment::factory()->create(['folio_id' => $folio->id]);
    Payment::factory()->create(['folio_id' => $folio->id, 'refund_of_id' => $first->id, 'receipt_number' => null, 'amount' => '10.00']);
    $other = pageReservation($property);
    Payment::factory()->create(['folio_id' => Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $other->id])->id]);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page->where('receiptPaymentIds', [$first->id, $second->id]));
    $this->actingAs($user)->get(pageUrl($property, pageReservation($property)))->assertInertia(fn (Assert $page) => $page->where('receiptPaymentIds', []));

    [$staff] = pageStaffWith(['reservations.view']);
    $staffReservation = pageReservation($staff->property);
    Payment::factory()->create(['folio_id' => Folio::factory()->create(['property_id' => $staff->property_id, 'reservation_id' => $staffReservation->id])->id]);
    $this->actingAs($staff)->get(pageUrl($staff->property, $staffReservation))->assertInertia(fn (Assert $page) => $page->where('receiptPaymentIds', []));
});

test('the money figures of the summary card match the booking summary', function () {
    [$user, $property] = pageOwner();
    $directBill = TransactionCode::factory()->system(SystemTransactionCode::DirectBillPayment)->create(['property_id' => $property->id]);
    $reservation = pageReservation($property);
    pageUnit($reservation);
    $folio = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    FolioLine::factory()->for($folio)->create(['unit_amount' => '300.00', 'amount' => '300.00']);
    FolioLine::factory()->for($folio)->payment('120.00')->create();
    FolioLine::factory()->for($folio)->payment('80.00')->create(['transaction_code_id' => $directBill->id]);

    $summary = app(BookingSummary::class)->for($property, $reservation);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('money.total', $summary->total())
        ->where('money.paid', '120.00')
        ->where('money.billedToCompany', '80.00')
        ->where('money.stillToPay', $summary->balanceDue)
        ->where('money.isCredit', false));
});

test('the money figures read credit when paid exceeds the total and zero with nothing booked', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    pageUnit($reservation);
    $folio = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    FolioLine::factory()->for($folio)->payment('250.00')->create();
    $empty = pageReservation($property);
    pageUnit($empty);

    $this->actingAs($user)->get(pageUrl($property, $reservation))->assertInertia(fn (Assert $page) => $page
        ->where('money.paid', '250.00')
        ->where('money.stillToPay', '250.00')
        ->where('money.isCredit', true));

    $this->get(pageUrl($property, $empty))->assertInertia(fn (Assert $page) => $page
        ->where('money.total', '0.00')
        ->where('money.stillToPay', '0.00')
        ->where('money.isCredit', false));
});

test('reservation Guests offers masked ID documents and saves a manually typed passport without leaving the booking', function () {
    [$user, $property] = pageOwner();
    $reservation = pageReservation($property);
    $unit = pageUnit($reservation);
    $guest = $reservation->booker;
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id]);
    GuestIdentityDocument::factory()->for($guest)->create(['number' => '900101141234']);
    $url = pageUrl($property, $reservation, 'reservations.guests');

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('canViewDocuments', true)
        ->has('identityDocumentTypes', 3)
        ->where('guests.0.documents.0.maskedNumber', '•••• 1234')
        ->where('guests.0.documents.0.number', null));
    $this->from($url)->post(route('guests.documents.store', [$property->code, $guest]), [
        'type' => 'passport', 'number' => 'a 1234567', 'issuing_country_code' => 'CN',
    ])->assertRedirect($url)->assertInertiaFlash('toast.type', 'success');

    expect($guest->documents()->where('type', 'passport')->sole()->number)->toBe('A1234567');

    $staff = User::factory()->for($property)->withPermissions(['reservations.view', 'guests.view', 'guests.manage'])->create();
    $this->actingAs($staff)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('canViewDocuments', false)->where('guests.0.documents', []));
});
