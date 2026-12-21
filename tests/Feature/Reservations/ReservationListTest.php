<?php

use App\Enums\BuiltinReservationView;
use App\Enums\DefaultRoleEnum;
use App\Enums\RemarkKind;
use App\Enums\ReservationStatus;
use App\Enums\ReservationViewRule;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\Bed;
use App\Models\BookingSource;
use App\Models\BusinessDate;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\MarketSegment;
use App\Models\Property;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationRemark;
use App\Models\ReservationUnit;
use App\Models\ReservationView;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\TransactionCode;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * An owner whose property has settings, so the list can read the currency and the room assignment setting.
 *
 * @return array{0: User, 1: Property}
 */
function listOwner(DefaultRoleEnum $role = DefaultRoleEnum::Owner): array
{
    $user = User::factory()->withRole($role)->create();
    if (! PropertySetting::query()->where('property_id', $user->property_id)->exists()) {
        PropertySetting::factory()->for($user->property)->create();
    }

    return [$user, $user->property];
}

/**
 * A reservation of the property with units. Each unit is an array of unit attributes, with the optional keys
 * `nights` (false for none) and `room_type` (a RoomType). Nights are priced at 100.00.
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<array<string, mixed>>|null  $units
 */
function listReservation(Property $property, array $attributes = [], ?array $units = null): Reservation
{
    $reservation = Reservation::factory()->create(['property_id' => $property->id, ...$attributes]);

    foreach ($units ?? [[]] as $unit) {
        $withNights = $unit['nights'] ?? true;
        $roomType = $unit['room_type'] ?? null;
        unset($unit['nights'], $unit['room_type']);
        $factory = ReservationUnit::factory()->for($reservation);
        $factory = $withNights ? $factory->withNights() : $factory;
        $factory->create([
            'arrival_date' => '2026-10-12',
            'departure_date' => '2026-10-15',
            ...($roomType === null ? [] : ['room_type_id' => $roomType->id]),
            ...$unit,
        ]);
    }

    return $reservation;
}

/**
 * @return array<string, mixed>
 */
function listUrl(Property $property, array $query = []): string
{
    return route('reservations.index', ['property' => $property->code, ...$query]);
}

/**
 * @return list<string>
 */
function listedReferences(User $user, Property $property, array $query = []): array
{
    $references = [];

    test()->actingAs($user)->get(listUrl($property, $query))
        ->assertInertia(function (Assert $page) use (&$references): void {
            $references = collect($page->toArray()['props']['reservations']['data'])->pluck('reference')->all();
        });

    return $references;
}

test('reservations.view roles can open the list and others cannot', function (DefaultRoleEnum $role, int $status) {
    [$user, $property] = listOwner($role);

    $this->actingAs($user)->get(listUrl($property))->assertStatus($status);
})->with([
    [DefaultRoleEnum::Owner, 200],
    [DefaultRoleEnum::Manager, 200],
    [DefaultRoleEnum::FrontDesk, 200],
    [DefaultRoleEnum::Finance, 200],
    [DefaultRoleEnum::Housekeeping, 403],
]);

test('another property\'s code returns 404', function () {
    [$user] = listOwner();
    $other = Property::factory()->create();

    $this->actingAs($user)->get(listUrl($other))->assertNotFound();
});

test('only the property\'s own reservations are listed', function () {
    [$user, $property] = listOwner();
    $own = listReservation($property);
    listReservation(Property::factory()->create());

    expect(listedReferences($user, $property))->toBe([$own->reference]);
});

test('the list sends one item with its stay, units, occupancy, total and source', function () {
    [$user, $property] = listOwner();
    $reservation = listReservation($property, ['booking_source_id' => BookingSource::factory()->ota()->create(['property_id' => $property->id])->id, 'external_reference' => 'BK-77', 'group_name' => 'Tan trip'], [
        ['adults' => 2, 'children' => 1],
        ['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-16', 'adults' => 1],
    ]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->component('reservations/index')
        ->where('currency.code', 'MYR')
        ->where('reservations.data.0.id', $reservation->id)
        ->where('reservations.data.0.title', 'Tan trip')
        ->where('reservations.data.0.isGroup', true)
        ->where('reservations.data.0.unitCount', 2)
        ->where('reservations.data.0.adults', 3)
        ->where('reservations.data.0.children', 1)
        ->where('reservations.data.0.firstArrival', '2026-10-12')
        ->where('reservations.data.0.lastDeparture', '2026-10-16')
        ->where('reservations.data.0.nights', 4)
        ->where('reservations.data.0.total', '600.00')
        ->where('reservations.data.0.source', [
            'name' => 'Booking.com',
            'type' => 'ota',
            'icon' => null,
            'letters' => 'B',
            'color' => 'blue',
            'logoUrl' => null,
        ])
        ->where('reservations.data.0.externalReference', 'BK-77')
        ->where('reservations.data.0.status.label', 'Confirmed')
        ->where('reservations.data.0.bookedOn', now()->toDateString())
        ->has('reservations.data.0.roomTypes', 2));
});

test('units that do not hold inventory are left out of the total and occupancy, and dates fall back to all units', function () {
    [$user, $property] = listOwner();
    listReservation($property, [], [
        ['adults' => 2],
        ['adults' => 3, 'status' => 'cancelled', 'arrival_date' => '2026-10-11'],
    ]);
    $cancelled = listReservation($property, ['status' => ReservationStatus::Cancelled], [
        ['status' => 'cancelled', 'arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22'],
    ]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.unitCount', 1)
        ->where('reservations.data.0.adults', 2)
        ->where('reservations.data.0.total', '300.00')
        ->where('reservations.data.0.firstArrival', '2026-10-12')
        ->where('reservations.data.1.id', $cancelled->id)
        ->where('reservations.data.1.total', '0.00')
        ->where('reservations.data.1.firstArrival', '2026-10-20')
        ->where('reservations.data.1.unitCount', 1));
});

test('by default only stays that end after the business date are listed', function () {
    [$user, $property] = listOwner();
    $past = listReservation($property, [], [['arrival_date' => '2026-10-01', 'departure_date' => '2026-10-10']]);
    $leaving = listReservation($property, [], [['arrival_date' => '2026-10-08', 'departure_date' => '2026-10-11']]);
    $future = listReservation($property, [], [['arrival_date' => '2026-12-01', 'departure_date' => '2026-12-03']]);

    expect(listedReferences($user, $property))->toBe([$leaving->reference, $future->reference])
        ->and(listedReferences($user, $property))->not->toContain($past->reference);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('filters.stay', ['mode' => 'default', 'from' => '2026-10-10', 'to' => null]));
});

test('the default stay starts at the current business date when the property has one', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-20']);
    $before = listReservation($property, [], [['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']]);
    $after = listReservation($property, [], [['arrival_date' => '2026-10-19', 'departure_date' => '2026-10-21']]);

    expect(listedReferences($user, $property))->toBe([$after->reference])
        ->and(listedReferences($user, $property))->not->toContain($before->reference);
});

test('filter stay all lists every date', function () {
    [$user, $property] = listOwner();
    $past = listReservation($property, [], [['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-03']]);
    $future = listReservation($property);

    expect(listedReferences($user, $property, ['filter' => ['stay' => 'all']]))->toBe([$past->reference, $future->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['stay' => 'all']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.stay.mode', 'all'));
});

test('a stay range matches stays that overlap it, with the departure day free', function (string $stay, bool $listed) {
    [$user, $property] = listOwner();
    $reservation = listReservation($property);

    expect(in_array($reservation->reference, listedReferences($user, $property, ['filter' => ['stay' => $stay]]), true))->toBe($listed);
})->with([
    'ends on the arrival day' => ['2026-10-01_2026-10-12', true],
    'ends the day before arrival' => ['2026-10-01_2026-10-11', false],
    'starts on the last night' => ['2026-10-14_2026-10-30', true],
    'starts on the departure day' => ['2026-10-15_2026-10-30', false],
    'open end from the first night' => ['2026-10-12_', true],
    'open start to the arrival day' => ['_2026-10-12', true],
    'open start before the arrival day' => ['_2026-10-11', false],
]);

test('a malformed stay falls back to the default', function () {
    [$user, $property] = listOwner();

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['stay' => 'tomorrow']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.stay.mode', 'default'));
});

test('the in house tab lists reservations with a unit staying, by the unit rule, and an unknown tab opens All', function () {
    [$user, $property] = listOwner();
    $confirmed = listReservation($property);
    $inHouse = listReservation($property, ['status' => ReservationStatus::InHouse], [['arrival_date' => '2026-10-09', 'departure_date' => '2026-10-12', 'status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    $group = listReservation($property, ['status' => ReservationStatus::InHouse], [
        ['arrival_date' => '2026-10-09', 'departure_date' => '2026-10-12', 'status' => UnitStatus::CheckedIn, 'checked_in_at' => now()],
        ['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15'],
    ]);
    $leavingToday = listReservation($property, ['status' => ReservationStatus::InHouse], [['arrival_date' => '2026-10-08', 'departure_date' => '2026-10-10', 'status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'in_house']]))->toEqualCanonicalizing([$inHouse->reference, $group->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'in_house', 'stay' => '2026-10-09_2026-10-09']]))->toEqualCanonicalizing([$inHouse->reference, $group->reference, $leavingToday->reference])
        ->and(listedReferences($user, $property, ['filter' => ['status' => 'bogus']]))->toEqualCanonicalizing([$confirmed->reference, $inHouse->reference, $group->reference]);
});

test('the status filter keeps the ticked statuses and ignores unknown ones', function () {
    [$user, $property] = listOwner();
    $confirmed = listReservation($property);
    listReservation($property, ['status' => ReservationStatus::InHouse]);
    $cancelled = listReservation($property, ['status' => ReservationStatus::Cancelled]);

    expect(listedReferences($user, $property, ['filter' => ['statuses' => 'confirmed,cancelled']]))->toEqualCanonicalizing([$confirmed->reference, $cancelled->reference])
        ->and(listedReferences($user, $property, ['filter' => ['statuses' => 'cancelled,bogus']]))->toBe([$cancelled->reference])
        ->and(listedReferences($user, $property, ['filter' => ['statuses' => 'bogus']]))->toHaveCount(3);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['statuses' => 'cancelled,bogus,confirmed']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.statuses', ['confirmed', 'cancelled'])->where('filters.tab', 'all'));
});

test('an old status tab link opens All with that status ticked', function () {
    [$user, $property] = listOwner();
    listReservation($property);
    $cancelled = listReservation($property, ['status' => ReservationStatus::Cancelled]);

    expect(listedReferences($user, $property, ['filter' => ['status' => 'cancelled']]))->toBe([$cancelled->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['status' => 'cancelled']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.tab', 'all')->where('filters.statuses', ['cancelled']));
});

test('the in house tab ignores the status filter', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['status' => ReservationStatus::Cancelled]);
    $inHouse = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'in_house', 'statuses' => 'cancelled']]))->toBe([$inHouse->reference]);
});

test('the diet tab lists reservations with a dietary remark, leaves out cancelled ones and follows the stay filter', function () {
    [$user, $property] = listOwner();
    $dietary = listReservation($property);
    ReservationRemark::factory()->for($dietary)->create(['kind' => RemarkKind::Dietary, 'body' => 'Allergic to prawn']);
    $housekeeping = listReservation($property);
    ReservationRemark::factory()->for($housekeeping)->create(['kind' => RemarkKind::Housekeeping]);
    $cancelled = listReservation($property, ['status' => ReservationStatus::Cancelled]);
    ReservationRemark::factory()->for($cancelled)->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegan']);
    $past = listReservation($property, ['status' => ReservationStatus::Completed], [['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-02']]);
    ReservationRemark::factory()->for($past)->create(['kind' => RemarkKind::Dietary, 'body' => 'Halal']);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'diet']]))->toBe([$dietary->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'diet', 'stay' => 'all']]))->toEqualCanonicalizing([$dietary->reference, $past->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'diet']]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.tab', 'diet')
        ->where('views.4.count', 1)
        ->where('reservations.data.0.dietary', 'Allergic to prawn'));
});

test('the diet view takes the status filter, any brings back cancelled, and its count follows the search', function () {
    [$user, $property] = listOwner();
    $dietary = listReservation($property, ['status' => ReservationStatus::InHouse]);
    ReservationRemark::factory()->for($dietary)->create(['kind' => RemarkKind::Dietary, 'body' => 'No pork']);
    $cancelled = listReservation($property, ['status' => ReservationStatus::Cancelled]);
    ReservationRemark::factory()->for($cancelled)->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegan']);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'diet', 'statuses' => 'confirmed']]))->toBe([])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'diet', 'statuses' => 'in_house']]))->toBe([$dietary->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'diet', 'statuses' => 'any']]))->toEqualCanonicalizing([$dietary->reference, $cancelled->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['search' => 'no-such-guest']]))
        ->assertInertia(fn (Assert $page) => $page->where('views.4.count', 0));
});

test('every list item carries its dietary remark, or null without one', function () {
    [$user, $property] = listOwner();
    $reservation = listReservation($property);
    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Package, 'body' => 'TK01']);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.dietary', null));

    ReservationRemark::factory()->for($reservation)->create(['kind' => RemarkKind::Dietary, 'body' => 'Allergic to prawn']);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page->where('reservations.data.0.dietary', 'Allergic to prawn'));
});

test('the list sends the source badge with an icon for a Direct source', function () {
    [$user, $property] = listOwner();
    $source = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Phone', 'badge_icon' => 'phone', 'badge_letters' => null, 'badge_color' => 'green']);
    listReservation($property, ['booking_source_id' => $source->id]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.source', [
            'name' => 'Phone',
            'type' => 'direct',
            'icon' => 'phone',
            'letters' => null,
            'color' => 'green',
            'logoUrl' => null,
        ]));
});

test('the source filter narrows the list', function () {
    [$user, $property] = listOwner();
    listReservation($property);
    $phone = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Phone']);
    $inactive = BookingSource::factory()->inactive()->create(['property_id' => $property->id, 'name' => 'Old desk']);
    $onPhone = listReservation($property, ['booking_source_id' => $phone->id]);
    $onInactive = listReservation($property, ['booking_source_id' => $inactive->id]);
    $foreign = BookingSource::factory()->create();

    expect(listedReferences($user, $property, ['filter' => ['source' => (string) $phone->id]]))->toBe([$onPhone->reference])
        ->and(listedReferences($user, $property, ['filter' => ['source' => (string) $inactive->id]]))->toBe([$onInactive->reference])
        ->and(listedReferences($user, $property, ['filter' => ['source' => "{$phone->id},{$inactive->id},x"]]))->toEqualCanonicalizing([$onPhone->reference, $onInactive->reference])
        ->and(listedReferences($user, $property, ['filter' => ['source' => (string) $foreign->id]]))->toBe([])
        ->and(listedReferences($user, $property, ['filter' => ['source' => 'phone']]))->toHaveCount(3);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->has('sources', 3)
        ->where('sources.2.isActive', false)
        ->where('sources.2.typeLabel', 'Direct'));
});

test('the remarks filter keeps reservations with a remark of any ticked kind with text and ignores an unknown kind', function () {
    [$user, $property] = listOwner();
    listReservation($property);
    $housekeeping = listReservation($property);
    ReservationRemark::factory()->for($housekeeping)->create(['kind' => RemarkKind::Housekeeping, 'body' => 'Extra towels']);
    $payment = listReservation($property);
    ReservationRemark::factory()->for($payment)->create(['kind' => RemarkKind::Payment, 'body' => 'Pays by company']);
    $blank = listReservation($property);
    ReservationRemark::factory()->for($blank)->create(['kind' => RemarkKind::Housekeeping, 'body' => '']);

    expect(listedReferences($user, $property, ['filter' => ['remark' => 'housekeeping']]))->toBe([$housekeeping->reference])
        ->and(listedReferences($user, $property, ['filter' => ['remark' => 'payment']]))->toBe([$payment->reference])
        ->and(listedReferences($user, $property, ['filter' => ['remark' => 'housekeeping,payment']]))->toEqualCanonicalizing([$housekeeping->reference, $payment->reference])
        ->and(listedReferences($user, $property, ['filter' => ['remark' => 'package']]))->toBe([])
        ->and(listedReferences($user, $property, ['filter' => ['remark' => 'nonsense']]))->toHaveCount(4);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['remark' => 'nonsense']]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.remarks', [])
        ->has('remarkKinds', 4)
        ->where('remarkKinds.1', ['value' => 'dietary', 'label' => 'Dietary']));
    $this->actingAs($user)->get(listUrl($property, ['filter' => ['remark' => 'payment,nonsense,housekeeping']]))
        ->assertInertia(fn (Assert $page) => $page->where('filters.remarks', ['housekeeping', 'payment']));
});

test('the tab counts follow the remarks filter', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    $inHouse = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    ReservationRemark::factory()->for($inHouse)->create(['kind' => RemarkKind::Dietary, 'body' => 'Vegan']);
    ReservationRemark::factory()->for($inHouse)->create(['kind' => RemarkKind::Housekeeping, 'body' => 'Late make-up']);
    $dietary = listReservation($property);
    ReservationRemark::factory()->for($dietary)->create(['kind' => RemarkKind::Dietary, 'body' => 'Halal']);

    $counts = fn (array $query): array => collect(test()->actingAs($user)->get(listUrl($property, $query))->original->getData()['page']['props']['views'])
        ->mapWithKeys(fn (array $row): array => [$row['key'] => $row['count']])
        ->all();

    expect($counts([]))->toBe(['all' => 3, 'arrivals' => 0, 'departures' => 0, 'in_house' => 2, 'diet' => 2])
        ->and($counts(['filter' => ['remark' => 'housekeeping']]))->toBe(['all' => 1, 'arrivals' => 0, 'departures' => 0, 'in_house' => 1, 'diet' => 1]);
});

test('the tab and status counts follow every filter except the status, and All follows the ticked statuses', function () {
    [$user, $property] = listOwner();
    $phone = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Phone'])->id;
    listReservation($property, ['booking_source_id' => $phone]);
    listReservation($property, ['booking_source_id' => $phone, 'status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    listReservation($property, ['booking_source_id' => $phone, 'status' => ReservationStatus::Cancelled]);
    listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    listReservation($property, ['status' => ReservationStatus::Completed], [['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-02']]);

    $counts = fn (array $query, string $prop): array => collect(test()->actingAs($user)->get(listUrl($property, $query))->original->getData()['page']['props'][$prop])
        ->mapWithKeys(fn (array $row): array => [$row['key'] ?? $row['value'] => $row['count']])
        ->all();

    expect($counts([], 'views'))->toBe(['all' => 4, 'arrivals' => 0, 'departures' => 0, 'in_house' => 2, 'diet' => 0])
        ->and($counts([], 'statusOptions'))->toBe(['confirmed' => 1, 'in_house' => 2, 'completed' => 0, 'cancelled' => 1])
        ->and($counts(['filter' => ['source' => (string) $phone, 'statuses' => 'cancelled']], 'views'))->toBe(['all' => 1, 'arrivals' => 0, 'departures' => 0, 'in_house' => 1, 'diet' => 0])
        ->and($counts(['filter' => ['source' => (string) $phone, 'statuses' => 'cancelled']], 'statusOptions'))->toBe(['confirmed' => 1, 'in_house' => 1, 'completed' => 0, 'cancelled' => 1])
        ->and($counts(['filter' => ['stay' => 'all']], 'statusOptions'))->toBe(['confirmed' => 1, 'in_house' => 2, 'completed' => 1, 'cancelled' => 1]);
});

test('the tabs are All, Arrivals, Departures, In house and Diet, and the status options follow the enum', function () {
    [$user, $property] = listOwner();

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->has('views', 5)
        ->where('views.0.name', 'All')
        ->where('views.0.icon', 'calendar-days')
        ->where('views.1.name', 'Arrivals')
        ->where('views.2.key', 'departures')
        ->where('views.3.name', 'In house')
        ->where('views.4.key', 'diet')
        ->where('views.4.name', 'Diet')
        ->where('views.4.statuses', ['confirmed', 'in_house', 'completed'])
        ->where('views.4.remarks', ['dietary'])
        ->where('openView.key', 'all')
        ->has('statusOptions', 4)
        ->where('statusOptions.0.value', 'confirmed')
        ->where('statusOptions.3.value', 'cancelled')
        ->where('filters.statuses', [])
        ->where('movementDate', null));
});

test('the arrivals tab lists reservations with a unit still to check in on the business date', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    $arriving = listReservation($property);
    $group = listReservation($property, [], [[], []]);
    listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    listReservation($property, [], [['arrival_date' => '2026-10-13']]);
    listReservation($property, ['status' => ReservationStatus::Cancelled], [['status' => UnitStatus::Cancelled]]);
    listReservation($property, [], [['status' => UnitStatus::NoShow]]);
    listReservation(Property::factory()->create());

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals']]))->toEqualCanonicalizing([$arriving->reference, $group->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'arrivals']]))->assertInertia(fn (Assert $page) => $page
        ->where('movementDate', '2026-10-12')
        ->where('views.1.count', 2));
});

test('the departures tab lists units still to check out on the business date and skips the stay filter', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-15']);
    $leaving = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    listReservation($property, ['status' => ReservationStatus::Completed], [['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]]);
    listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'departure_date' => '2026-10-16', 'checked_in_at' => now()]]);
    listReservation($property);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'departures']]))->toBe([$leaving->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'departures', 'stay' => '2026-11-01_']]))->toBe([$leaving->reference])
        ->and(listedReferences($user, $property))->not->toContain($leaving->reference);
});

test('a picked day replaces the date of the arrivals and departures tabs and their counts', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    listReservation($property);
    $tomorrow = listReservation($property, [], [['arrival_date' => '2026-10-13']]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals', 'day' => '2026-10-13']]))->toBe([$tomorrow->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'departures', 'day' => '2026-10-13']]))->assertInertia(fn (Assert $page) => $page
        ->where('quickDatesFrom', '2026-10-12')
        ->where('businessDate.date', '2026-10-12')
        ->where('movementDate', '2026-10-13')
        ->where('filters.day', '2026-10-13')
        ->where('views.0.count', 2)
        ->where('views.1.count', 1));

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'arrivals', 'day' => '2026-13-40']]))->assertInertia(fn (Assert $page) => $page
        ->where('movementDate', '2026-10-12')
        ->where('filters.day', ''));
});

test('everyone on the arrivals tab also lists units already checked in, and its count follows the mode', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    $arriving = listReservation($property);
    $checkedIn = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    listReservation($property, [], [['arrival_date' => '2026-10-13']]);
    listReservation($property, ['status' => ReservationStatus::Cancelled], [['status' => UnitStatus::Cancelled]]);
    listReservation($property, [], [['status' => UnitStatus::NoShow]]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals', 'movement' => 'all']]))->toEqualCanonicalizing([$arriving->reference, $checkedIn->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals', 'movement' => 'nonsense']]))->toBe([$arriving->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'arrivals', 'movement' => 'all']]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.movement', 'all')
        ->where('views.1.count', 2));
    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'arrivals']]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.movement', '')
        ->where('views.1.count', 1));
});

test('everyone on the departures tab also lists units already checked out', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-15']);
    $leaving = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);
    $left = listReservation($property, ['status' => ReservationStatus::Completed], [['status' => UnitStatus::CheckedOut, 'checked_in_at' => now()->subDay(), 'checked_out_at' => now()]]);
    listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'departure_date' => '2026-10-16', 'checked_in_at' => now()]]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'departures', 'movement' => 'all']]))->toEqualCanonicalizing([$leaving->reference, $left->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => 'departures', 'movement' => 'all']]))
        ->assertInertia(fn (Assert $page) => $page->where('views.2.count', 2));
});

test('the movement counts follow the search and ignore the stay filter', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['external_reference' => 'OTA-1'], [['arrival_date' => '2026-10-10']]);
    listReservation($property, [], [['arrival_date' => '2026-10-10']]);
    listReservation($property, ['status' => ReservationStatus::InHouse], [['arrival_date' => '2026-10-08', 'departure_date' => '2026-10-10', 'status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['stay' => '2026-12-01_']]))->assertInertia(fn (Assert $page) => $page
        ->where('views.1.count', 2)
        ->where('views.2.count', 1));
    $this->actingAs($user)->get(listUrl($property, ['filter' => ['search' => 'ota-1']]))->assertInertia(fn (Assert $page) => $page
        ->where('views.1.count', 1)
        ->where('views.2.count', 0));
});

test('search finds the reference, the short code, the external reference and the booker', function () {
    [$user, $property] = listOwner();
    $byReference = listReservation($property, ['external_reference' => 'OTA-5521']);
    $byCode = listReservation($property, ['short_code' => 'K7M2QX']);
    $booker = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Zainab Karim', 'email' => 'zainab@example.com']);
    $byBooker = listReservation($property, ['booker_guest_id' => $booker->id]);
    listReservation($property);

    expect(listedReferences($user, $property, ['filter' => ['search' => $byReference->reference]]))->toBe([$byReference->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => 'ota-5521']]))->toBe([$byReference->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => 'k7m2qx']]))->toBe([$byCode->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => 'zainab k']]))->toBe([$byBooker->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => 'zainab@example']]))->toBe([$byBooker->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => 'nobody at all']]))->toBe([]);
});

test('search finds a guest of any unit, and a local phone number matches the stored E.164 number', function () {
    [$user, $property] = listOwner();
    $reservation = listReservation($property, [], [[], []]);
    listReservation($property);
    $occupant = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Wira Hamid', 'phone' => '+60123456789']);
    UnitGuest::factory()->create(['reservation_unit_id' => $reservation->units()->orderByDesc('id')->value('id'), 'guest_id' => $occupant->id]);

    expect(listedReferences($user, $property, ['filter' => ['search' => 'wira']]))->toBe([$reservation->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => '012-345 6789']]))->toBe([$reservation->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => '+60 12 345 6789']]))->toBe([$reservation->reference])
        ->and(listedReferences($user, $property, ['filter' => ['search' => '0199999999']]))->toBe([]);
});

test('search never finds a guest of another property and counts follow it', function () {
    [$user, $property] = listOwner();
    $reservation = listReservation($property);
    $foreign = Guest::factory()->create(['full_name' => 'Wira Hamid']);
    listReservation(Property::factory()->create(), ['booker_guest_id' => $foreign->id]);
    UnitGuest::factory()->create(['reservation_unit_id' => $reservation->units()->value('id'), 'guest_id' => Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Local Guest'])->id]);

    expect(listedReferences($user, $property, ['filter' => ['search' => 'wira']]))->toBe([]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['search' => 'local guest']]))
        ->assertInertia(fn (Assert $page) => $page->where('views.0.count', 1)->where('statusOptions.0.count', 1));
});

test('the list sorts by arrival, departure, reference, total and booked date, either way', function () {
    [$user, $property] = listOwner();
    $a = listReservation($property, ['created_at' => '2026-09-03 10:00:00'], [['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-21']]);
    $b = listReservation($property, ['created_at' => '2026-09-01 10:00:00'], [['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-30']]);
    $c = listReservation($property, ['created_at' => '2026-09-02 10:00:00'], [['arrival_date' => '2026-10-15', 'departure_date' => '2026-10-17']]);
    $refs = fn (string $sort): array => listedReferences($user, $property, ['sort' => $sort]);

    expect($refs('arrival'))->toBe([$b->reference, $c->reference, $a->reference])
        ->and($refs('-arrival'))->toBe([$a->reference, $c->reference, $b->reference])
        ->and($refs('departure'))->toBe([$c->reference, $a->reference, $b->reference])
        ->and($refs('-total'))->toBe([$b->reference, $c->reference, $a->reference])
        ->and($refs('total'))->toBe([$a->reference, $c->reference, $b->reference])
        ->and($refs('booked'))->toBe([$b->reference, $c->reference, $a->reference])
        ->and($refs('-booked'))->toBe([$a->reference, $c->reference, $b->reference])
        ->and($refs('reference'))->toBe(collect([$a, $b, $c])->pluck('reference')->sort()->values()->all())
        ->and($refs('-reference'))->toBe(collect([$a, $b, $c])->pluck('reference')->sort()->reverse()->values()->all());

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->has('sorts', 6)
        ->where('sorts.0', ['value' => 'arrival', 'label' => 'Arrival', 'ascending' => 'Earliest first', 'descending' => 'Latest first']));
});

test('paid and balance add up the folios that are not Voided, and are 0.00 without one', function () {
    [$user, $property] = listOwner();
    $group = listReservation($property, ['created_at' => '2026-09-01 10:00:00']);
    $master = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $group->id]);
    $unitFolio = Folio::factory()->forUnit($group->units()->first())->create(['property_id' => $property->id, 'reservation_id' => $group->id]);
    FolioLine::factory()->for($master)->create(['unit_amount' => '300.00', 'amount' => '300.00']);
    FolioLine::factory()->for($master)->create(['kind' => TransactionKind::Tax, 'unit_amount' => '36.00', 'amount' => '36.00']);
    FolioLine::factory()->for($unitFolio)->payment('200.00')->create();
    FolioLine::factory()->for($unitFolio)->create(['kind' => TransactionKind::Payment, 'description' => 'Refund', 'unit_amount' => '50.00', 'amount' => '50.00']);
    FolioLine::factory()->for(Folio::factory()->voided()->thirdParty()->create(['property_id' => $property->id, 'reservation_id' => $group->id]))->create(['unit_amount' => '999.00', 'amount' => '999.00']);

    $deposit = listReservation($property, ['created_at' => '2026-09-02 10:00:00']);
    FolioLine::factory()->for(Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $deposit->id]))->payment('300.00')->create();

    listReservation($property, ['created_at' => '2026-09-03 10:00:00']);
    $voidedOnly = listReservation($property, ['created_at' => '2026-09-04 10:00:00']);
    Folio::factory()->voided()->create(['property_id' => $property->id, 'reservation_id' => $voidedOnly->id]);

    $this->actingAs($user)->get(listUrl($property, ['sort' => 'booked']))->assertInertia(function (Assert $page): void {
        $rows = collect($page->toArray()['props']['reservations']['data']);

        expect($rows->pluck('paid')->all())->toBe(['150.00', '300.00', '0.00', '0.00'])
            ->and($rows->pluck('balance')->all())->toBe(['186.00', '-300.00', '0.00', '0.00'])
            ->and($rows->pluck('depositHeld.label')->all())->toBe([null, 'Deposit held', null, null]);
    });
});

test('a folio settled to the city ledger shows as billed to the company, not as paid, and a reversal nets it out', function () {
    [$user, $property] = listOwner();
    $directBill = TransactionCode::factory()->system(SystemTransactionCode::DirectBillPayment)->create(['property_id' => $property->id]);
    $settled = listReservation($property, ['created_at' => '2026-09-01 10:00:00']);
    $folio = Folio::factory()->master()->closed()->create(['property_id' => $property->id, 'reservation_id' => $settled->id]);
    FolioLine::factory()->for($folio)->create(['unit_amount' => '1700.00', 'amount' => '1700.00']);
    FolioLine::factory()->for($folio)->payment('300.00')->create();
    FolioLine::factory()->for($folio)->payment('1400.00')->create(['transaction_code_id' => $directBill->id]);

    $reversed = listReservation($property, ['created_at' => '2026-09-02 10:00:00']);
    $other = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reversed->id]);
    FolioLine::factory()->for($other)->create(['unit_amount' => '500.00', 'amount' => '500.00']);
    FolioLine::factory()->for($other)->payment('500.00')->create(['transaction_code_id' => $directBill->id]);
    FolioLine::factory()->for($other)->create(['kind' => TransactionKind::Payment, 'transaction_code_id' => $directBill->id, 'unit_amount' => '500.00', 'amount' => '500.00', 'reversal_of_id' => FolioLine::query()->where('folio_id', $other->id)->where('amount', '-500.00')->value('id')]);

    $this->actingAs($user)->get(listUrl($property, ['sort' => 'booked']))->assertInertia(function (Assert $page): void {
        $rows = collect($page->toArray()['props']['reservations']['data']);

        expect($rows->pluck('paid')->all())->toBe(['300.00', '0.00'])
            ->and($rows->pluck('billedToCompany')->all())->toBe(['1400.00', '0.00'])
            ->and($rows->pluck('balance')->all())->toBe(['0.00', '500.00']);
    });
});

test('the list sorts by balance either way, reading no folio as 0', function () {
    [$user, $property] = listOwner();
    $owing = listReservation($property);
    FolioLine::factory()->for(Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $owing->id]))->create();
    $none = listReservation($property);
    $deposit = listReservation($property);
    FolioLine::factory()->for(Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $deposit->id]))->payment('300.00')->create();

    expect(listedReferences($user, $property, ['sort' => 'balance']))->toBe([$deposit->reference, $none->reference, $owing->reference])
        ->and(listedReferences($user, $property, ['sort' => '-balance']))->toBe([$owing->reference, $none->reference, $deposit->reference]);
});

test('equal sort values are ordered by id and an unknown sort falls back to the view\'s', function () {
    [$user, $property] = listOwner();
    $first = listReservation($property);
    $second = listReservation($property);

    expect(listedReferences($user, $property))->toBe([$first->reference, $second->reference])
        ->and(listedReferences($user, $property, ['sort' => 'colour']))->toBe([$first->reference, $second->reference])
        ->and(listedReferences($user, $property, ['sort' => '-reference,arrival']))->toBe([$first->reference, $second->reference]);

    $this->actingAs($user)->get(listUrl($property, ['sort' => 'colour']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('sort', 'arrival'));
});

test('the list has 24 reservations a page and keeps the filters in the page links', function () {
    [$user, $property] = listOwner();
    Reservation::factory()->count(26)->create(['property_id' => $property->id])->each(
        fn (Reservation $reservation) => ReservationUnit::factory()->for($reservation)->create(['arrival_date' => '2026-10-12', 'departure_date' => '2026-10-15']),
    );

    $this->actingAs($user)->get(listUrl($property, ['sort' => '-reference']))->assertInertia(fn (Assert $page) => $page
        ->has('reservations.data', 24)
        ->where('reservations.meta.total', 26)
        ->where('reservations.meta.next_page_url', fn (string $url): bool => str_contains($url, 'sort=-reference') && str_contains($url, 'page=2')));
});

test('the room box shows the first night room or bed of each unit', function () {
    [$user, $property] = listOwner();
    $roomType = RoomType::factory()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '101']);
    $other = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '102']);
    $third = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '103']);
    $fourth = Room::factory()->for($property)->create(['room_type_id' => $roomType->id, 'number' => '104']);
    $single = listReservation($property, [], [['room_type' => $roomType]]);
    UnitNight::query()->whereIn('reservation_unit_id', $single->units()->pluck('id'))->update(['room_id' => $room->id]);
    $group = listReservation($property, ['group_name' => 'Trip'], [['room_type' => $roomType], ['room_type' => $roomType], ['room_type' => $roomType], ['room_type' => $roomType]]);
    foreach ($group->units()->orderBy('id')->get()->take(3) as $index => $unit) {
        UnitNight::query()->where('reservation_unit_id', $unit->id)->orderBy('date')->limit(1)->update(['room_id' => [$other, $third, $fourth][$index]->id]);
        UnitNight::query()->where('reservation_unit_id', $unit->id)->where('date', '>', '2026-10-12')->update(['room_id' => Room::factory()->for($property)->create(['room_type_id' => $roomType->id])->id]);
    }

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.state', 'assigned')
        ->where('reservations.data.0.roomBox.numbers', ['101'])
        ->has('reservations.data.0.roomBox.units', 1)
        ->where('reservations.data.0.roomBox.units.0.assigned', '101')
        ->where('reservations.data.0.roomBox.units.0.status.label', 'Confirmed')
        ->where('reservations.data.0.roomBox.units.0.arrivalDate', '2026-10-12')
        ->where('reservations.data.1.roomBox.state', 'assigned')
        ->where('reservations.data.1.roomBox.numbers', ['102', '103'])
        ->where('reservations.data.1.roomBox.more', 1)
        ->where('reservations.data.1.roomBox.count', 1)
        ->where('reservations.data.1.roomBox.units.3.assigned', null)
        ->where('reservations.data.1.roomBox.units.0.roomType', $roomType->name));
});

test('a cancelled reservation lists its units in the room box with their status', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['status' => ReservationStatus::Cancelled], [['status' => 'cancelled']]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.state', 'cancelled')
        ->has('reservations.data.0.roomBox.units', 1)
        ->where('reservations.data.0.roomBox.units.0.status.label', 'Cancelled')
        ->where('reservations.data.0.roomBox.units.0.assigned', null));
});

test('the room box shows a bed label for a bed unit', function () {
    [$user, $property] = listOwner();
    $roomType = RoomType::factory()->bed()->for($property)->create();
    $room = Room::factory()->for($property)->create(['room_type_id' => $roomType->id]);
    $bed = Bed::factory()->create(['room_id' => $room->id, 'label' => 'D1-2']);
    $reservation = listReservation($property, [], [['room_type' => $roomType]]);
    UnitNight::query()->whereIn('reservation_unit_id', $reservation->units()->pluck('id'))->update(['bed_id' => $bed->id]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.numbers', ['D1-2']));
});

test('the room box has a warning state for rooms and beds not assigned', function () {
    [$user, $property] = listOwner();
    $bedType = RoomType::factory()->bed()->for($property)->create();
    $room = listReservation($property);
    $bed = listReservation($property, [], [['room_type' => $bedType]]);
    $group = listReservation($property, ['group_name' => 'Trip'], [[], []]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.state', 'unassigned')
        ->where('reservations.data.0.roomBox.tone', 'warning')
        ->where('reservations.data.0.roomBox.isBed', false)
        ->where('reservations.data.0.roomBox.tooltip', 'Room not assigned')
        ->where('reservations.data.1.roomBox.isBed', true)
        ->where('reservations.data.1.roomBox.tooltip', 'Bed not assigned')
        ->where('reservations.data.2.roomBox.count', 2)
        ->where('reservations.data.2.roomBox.tooltip', '2 units without a room or bed'));

    expect([$room->id, $bed->id, $group->id])->not->toBeEmpty();
});

test('the room box says check-in assigns the room when the property assigns rooms and none was free', function () {
    [$user, $property] = listOwner();
    $property->settings->forceFill(['auto_assign_rooms' => true])->save();
    listReservation($property);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.state', 'auto_assign')
        ->where('reservations.data.0.roomBox.tone', 'neutral')
        ->where('reservations.data.0.roomBox.tooltip', 'No free room when booked. Check-in assigns one.'));
});

test('the room box shows cancelled and no-show', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['status' => ReservationStatus::Cancelled], [['status' => 'cancelled']]);
    listReservation($property, ['status' => ReservationStatus::Completed], [['status' => 'no_show'], ['status' => 'cancelled']]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['stay' => 'all']]))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.roomBox.state', 'cancelled')
        ->where('reservations.data.0.roomBox.tooltip', 'Cancelled')
        ->where('reservations.data.0.isCancelled', true)
        ->where('reservations.data.1.roomBox.state', 'no_show')
        ->where('reservations.data.1.roomBox.tooltip', 'No-show'));
});

test('the markers show VIP, blacklisted, repeat and group', function () {
    [$user, $property] = listOwner();
    $vip = Guest::factory()->vip()->create(['property_id' => $property->id]);
    $blacklisted = Guest::factory()->blacklisted()->create(['property_id' => $property->id]);
    $repeat = Guest::factory()->create(['property_id' => $property->id]);
    $once = Guest::factory()->create(['property_id' => $property->id]);
    listReservation($property, ['booker_guest_id' => $vip->id], [[], []]);
    listReservation($property, ['booker_guest_id' => $blacklisted->id]);
    listReservation($property, ['booker_guest_id' => $repeat->id, 'status' => ReservationStatus::Completed], [['arrival_date' => '2026-08-01', 'departure_date' => '2026-08-03']]);
    listReservation($property, ['booker_guest_id' => $repeat->id]);
    listReservation($property, ['booker_guest_id' => $once->id, 'status' => ReservationStatus::Completed], [['arrival_date' => '2026-08-01', 'departure_date' => '2026-08-03']]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['stay' => 'all'], 'sort' => 'booked']))->assertInertia(function (Assert $page): void {
        $rows = collect($page->toArray()['props']['reservations']['data']);

        expect($rows->pluck('isVip')->all())->toBe([true, false, false, false, false])
            ->and($rows->pluck('isBlacklisted')->all())->toBe([false, true, false, false, false])
            ->and($rows->pluck('isGroup')->all())->toBe([true, false, false, false, false])
            ->and($rows->pluck('isRepeat')->all())->toBe([false, false, false, true, false]);
    });
});

test('the title is the group name or the booker, and the booker link needs guests.view', function () {
    [$user, $property] = listOwner();
    $booker = Guest::factory()->create(['property_id' => $property->id, 'full_name' => 'Tan Wei Ming']);
    listReservation($property, ['booker_guest_id' => $booker->id]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('reservations.data.0.title', 'Tan Wei Ming')
        ->where('reservations.data.0.bookerId', $booker->id));
});

test('the list needs a constant number of queries with lazy loading prevented', function () {
    [$user, $property] = listOwner();
    $roomType = RoomType::factory()->for($property)->create();

    $queries = function (int $added) use ($user, $property, $roomType): int {
        foreach (range(1, $added) as $ignored) {
            $reservation = listReservation($property, ['group_name' => 'Trip'], [['room_type' => $roomType], ['room_type' => $roomType]]);

            foreach ($reservation->units()->pluck('id') as $unitId) {
                UnitNight::query()->where('reservation_unit_id', $unitId)->update(['room_id' => Room::factory()->for($property)->create(['room_type_id' => $roomType->id])->id]);
            }

            $folio = Folio::factory()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
            FolioLine::factory()->for($folio)->create();
            FolioLine::factory()->for($folio)->payment()->create();
        }

        Model::preventLazyLoading();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->actingAs($user)->get(listUrl($property))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        Model::preventLazyLoading(false);

        return $count;
    };

    test()->actingAs($user)->get(listUrl($property))->assertOk();

    $few = $queries(2);
    $many = $queries(8);

    // The property's appearance setting (theme package) adds 1. The Finance menu's Payouts check
    // (`PropertyPayouts::isShown`, on every staff page since the rail) adds 2. The In house count by the unit rule
    // adds 1. The list reads the business date once for every view. The Fields layout and the relations of the fields a property can
    // show (company, sales person, market segment, meal plan) add 3. The saved views of the property add 1; the open
    // view's count is the page total, so it adds none. The Company, Sales person and Segment filter options add 3. The remarks of the units add 1. The logos of the booking sources add 1.
    expect($many)->toBe($few)->and($many)->toBeLessThanOrEqual(39);
});

test('staff see the all reservations item in the front desk context only with reservations.view', function () {
    [$owner, $property] = listOwner();
    [$housekeeping] = listOwner(DefaultRoleEnum::Housekeeping);

    $this->actingAs($owner)->get(route('dashboard', $property->code))->assertInertia(function (Assert $page) use ($property): void {
        $items = collect($page->toArray()['props']['navigation']['contexts'][0]['groups'])->firstWhere('label', 'Reservations')['items'];

        expect($items)->toHaveCount(1)
            ->and($items[0])->toMatchArray(['title' => 'All reservations', 'href' => "/p/{$property->code}/reservations", 'icon' => 'calendar-check', 'active' => false]);
    });

    $this->actingAs($owner)->get(listUrl($property))->assertInertia(function (Assert $page): void {
        $items = collect($page->toArray()['props']['navigation']['contexts'][0]['groups'])->firstWhere('label', 'Reservations')['items'];

        expect($items[0]['active'])->toBeTrue()
            ->and($page->toArray()['props']['navigation']['active'])->toBe('front-desk');
    });

    $this->actingAs($housekeeping)->get(route('dashboard', $housekeeping->property->code))->assertInertia(function (Assert $page): void {
        expect(collect($page->toArray()['props']['navigation']['contexts'][0]['groups'])->firstWhere('label', 'Reservations'))->toBeNull();
    });
});

test('the list says whether the property has any reservation, so the empty state can tell hidden from none', function () {
    [$user, $property] = listOwner();

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page->where('hasReservations', false)->has('reservations.data', 0));

    listReservation($property, [], [['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-03']]);

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page->where('hasReservations', true)->has('reservations.data', 0));
    $this->actingAs(User::factory()->create())->get(listUrl($property))->assertNotFound();
});

test('the list tells staff who may book from staff who may only view', function (DefaultRoleEnum $role, bool $canManage) {
    $user = User::factory()->withRole($role)->create();
    PropertySetting::factory()->for($user->property)->create();

    $this->actingAs($user)
        ->get(route('reservations.index', ['property' => $user->property->code]))
        ->assertInertia(fn ($page) => $page->where('canManage', $canManage));
})->with([[DefaultRoleEnum::Owner, true], [DefaultRoleEnum::FrontDesk, true], [DefaultRoleEnum::Finance, false]]);

test('the built-in views come from code with no row, and a stored row replaces or hides one', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    $arriving = listReservation($property);
    $checkedIn = listReservation($property, ['status' => ReservationStatus::InHouse], [['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()]]);

    expect(ReservationView::query()->count())->toBe(0);

    ReservationView::factory()->for($property)->builtin(BuiltinReservationView::Arrivals)->create(['name' => 'Today in', 'shows_everyone' => true]);
    ReservationView::factory()->for($property)->builtin(BuiltinReservationView::Diet)->hidden()->create();

    $this->actingAs($user)->get(listUrl($property))->assertInertia(fn (Assert $page) => $page
        ->has('views', 4)
        ->where('views.1.key', 'arrivals')
        ->where('views.1.name', 'Today in')
        ->where('views.1.movement', 'all')
        ->where('views.1.count', 2)
        ->where('views.3.key', 'in_house'));

    expect(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals']]))->toEqualCanonicalizing([$arriving->reference, $checkedIn->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => 'arrivals', 'movement' => 'todo']]))->toBe([$arriving->reference]);
});

test('a custom view keeps its rule, statuses, source, remark, relative dates and sort, and the URL replaces them for the visit', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    $phone = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Phone'])->id;
    $tomorrow = listReservation($property, ['booking_source_id' => $phone], [['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-14']]);
    $later = listReservation($property, ['booking_source_id' => $phone], [['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']]);
    $faraway = listReservation($property, ['booking_source_id' => $phone], [['arrival_date' => '2026-10-20', 'departure_date' => '2026-10-22']]);
    listReservation($property, ['booking_source_id' => $phone, 'status' => ReservationStatus::Cancelled], [['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-14']]);
    $walkIn = listReservation($property, [], [['arrival_date' => '2026-10-13', 'departure_date' => '2026-10-14']]);
    $view = ReservationView::factory()->for($property)->create([
        'name' => 'Phone this week',
        'date_offset_days' => 1,
        'date_span_days' => 3,
        'sort' => '-arrival',
    ]);
    $view->bookingSources()->attach($phone);
    $view->statuses()->create(['status' => ReservationStatus::Confirmed]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => (string) $view->id]]))->toBe([$later->reference, $tomorrow->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => (string) $view->id, 'source' => 'any']]))->toEqualCanonicalizing([$later->reference, $tomorrow->reference, $walkIn->reference])
        ->and(listedReferences($user, $property, ['filter' => ['tab' => (string) $view->id, 'stay' => 'all'], 'sort' => 'arrival']))->toBe([$tomorrow->reference, $later->reference, $faraway->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => (string) $view->id]]))->assertInertia(fn (Assert $page) => $page
        ->has('views', 6)
        ->where('views.5.key', (string) $view->id)
        ->where('views.5.name', 'Phone this week')
        ->where('views.5.count', 2)
        ->where('openView.key', (string) $view->id)
        ->where('openView.statuses', ['confirmed'])
        ->where('openView.sources', [(string) $phone])
        ->where('filters.tab', (string) $view->id)
        ->where('filters.sources', [(string) $phone])
        ->where('filters.stay', ['mode' => 'default', 'from' => '2026-10-13', 'to' => '2026-10-15'])
        ->where('sort', '-arrival'));
});

test('the company, sales person and segment filters keep any ticked value, and combine', function () {
    [$user, $property] = listOwner();
    [$tan, $lim] = Company::factory()->count(2)->create(['property_id' => $property->id])->all();
    $segment = MarketSegment::factory()->create(['property_id' => $property->id]);
    $onTan = listReservation($property, ['company_id' => $tan->id, 'sales_person_id' => $user->id]);
    $onLim = listReservation($property, ['company_id' => $lim->id, 'market_segment_id' => $segment->id]);
    listReservation($property);

    expect(listedReferences($user, $property, ['filter' => ['company' => "{$tan->id},{$lim->id}"]]))->toEqualCanonicalizing([$onTan->reference, $onLim->reference])
        ->and(listedReferences($user, $property, ['filter' => ['sales_person' => (string) $user->id]]))->toBe([$onTan->reference])
        ->and(listedReferences($user, $property, ['filter' => ['segment' => (string) $segment->id]]))->toBe([$onLim->reference])
        ->and(listedReferences($user, $property, ['filter' => ['company' => (string) $tan->id, 'segment' => (string) $segment->id]]))->toBe([]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['company' => (string) $tan->id]]))->assertInertia(fn (Assert $page) => $page
        ->where('filters.companies', [(string) $tan->id])
        ->where('statusOptions', fn ($options): bool => collect($options)->sum('count') === 1));
});

test('the company, sales person and segment filters list only what a booking or view of the property uses', function () {
    [$user, $property] = listOwner();
    $used = Company::factory()->create(['property_id' => $property->id, 'name' => 'Tan Travel']);
    $saved = Company::factory()->create(['property_id' => $property->id, 'name' => 'Lim Tours']);
    Company::factory()->create(['property_id' => $property->id, 'name' => 'Never booked']);
    $segment = MarketSegment::factory()->create(['property_id' => $property->id, 'name' => 'Leisure']);
    listReservation($property, ['company_id' => $used->id, 'market_segment_id' => $segment->id]);
    $segment->delete();
    ReservationView::factory()->for($property)->create()->companies()->attach($saved);
    $stranger = User::factory()->create();
    listReservation($stranger->property, ['sales_person_id' => $stranger->id]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['sales_person' => (string) $stranger->id]]))->assertInertia(fn (Assert $page) => $page
        ->where('filterOptions.companies', [['value' => (string) $saved->id, 'label' => 'Lim Tours'], ['value' => (string) $used->id, 'label' => 'Tan Travel']])
        ->where('filterOptions.marketSegments', [['value' => (string) $segment->id, 'label' => 'Leisure']])
        ->where('filterOptions.salesPeople', []));
});

test('a view keeps its deleted source, and the Source filter still lists it', function () {
    [$user, $property] = listOwner();
    listReservation($property);
    $deleted = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Old agent']);
    $view = ReservationView::factory()->for($property)->withSources($deleted)->create();
    $deleted->delete();

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => (string) $view->id]]))->assertInertia(fn (Assert $page) => $page
        ->has('reservations.data', 0)
        ->where('filters.sources', [(string) $deleted->id])
        ->where('sources', fn ($sources): bool => collect($sources)->contains('id', $deleted->id)));
});

test('a view with no date offset has all dates, and a movement view with one moves its date', function () {
    [$user, $property] = listOwner();
    BusinessDate::factory()->for($property)->create(['date' => '2026-10-12']);
    $past = listReservation($property, ['status' => ReservationStatus::Completed], [['arrival_date' => '2026-09-01', 'departure_date' => '2026-09-02']]);
    $tomorrow = listReservation($property, [], [['arrival_date' => '2026-10-13']]);
    $all = ReservationView::factory()->for($property)->create(['date_offset_days' => null]);
    $arrivalsTomorrow = ReservationView::factory()->for($property)->create(['rule' => ReservationViewRule::Arrivals, 'date_offset_days' => 1]);

    expect(listedReferences($user, $property, ['filter' => ['tab' => (string) $all->id]]))->toContain($past->reference)
        ->and(listedReferences($user, $property, ['filter' => ['tab' => (string) $arrivalsTomorrow->id]]))->toBe([$tomorrow->reference]);

    $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => (string) $arrivalsTomorrow->id]]))
        ->assertInertia(fn (Assert $page) => $page->where('movementDate', '2026-10-13'));
});

test('an old tab link opens its built-in view, and an unknown or other property view opens All', function () {
    [$user, $property] = listOwner();
    $other = ReservationView::factory()->create();

    foreach (['arrivals' => 'arrivals', 'departures' => 'departures', 'in_house' => 'in_house', 'dietary' => 'diet'] as $legacy => $key) {
        $this->actingAs($user)->get(listUrl($property, ['filter' => ['status' => $legacy]]))
            ->assertInertia(fn (Assert $page) => $page->where('filters.tab', $key)->where('filters.statuses', $key === 'diet' ? ['confirmed', 'in_house', 'completed'] : []));
    }

    foreach (['nonsense', (string) $other->id] as $tab) {
        $this->actingAs($user)->get(listUrl($property, ['filter' => ['tab' => $tab]]))
            ->assertInertia(fn (Assert $page) => $page->where('filters.tab', 'all')->has('views', 5));
    }
});

/**
 * @return list<array{label: string, count: int, continued: bool, references: list<string>}>
 */
function listedGroups(User $user, Property $property, array $query): array
{
    $groups = [];

    test()->actingAs($user)->get(listUrl($property, $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$groups): void {
            $props = $page->toArray()['props'];
            $references = collect($props['reservations']['data'])->pluck('reference', 'rowKey');
            $groups = array_map(fn (array $group): array => [
                'label' => $group['label'],
                'count' => $group['reservations'],
                'continued' => $group['isContinued'],
                'references' => array_map(fn (string $key): string => $references[$key], $group['rowKeys']),
            ], $props['groups']);
        });

    return $groups;
}

test('the list groups by each named field, A to Z with no value last, and keeps the sort inside a group', function (string $groupBy, string $column, string $model, string $noValue) {
    [$user, $property] = listOwner();
    $zebra = $model::factory()->create([...($model === User::class ? [] : ['property_id' => $property->id]), 'name' => 'Zebra']);
    $apple = $model::factory()->create([...($model === User::class ? [] : ['property_id' => $property->id]), 'name' => 'apple']);
    listReservation($property, ['reference' => 'R-1', $column => null]);
    listReservation($property, ['reference' => 'R-2', $column => $zebra->id]);
    listReservation($property, ['reference' => 'R-3', $column => $apple->id]);
    listReservation($property, ['reference' => 'R-4', $column => $zebra->id]);

    expect(listedGroups($user, $property, ['group_by' => $groupBy, 'sort' => '-reference']))->toBe([
        ['label' => 'apple', 'count' => 1, 'continued' => false, 'references' => ['R-3']],
        ['label' => 'Zebra', 'count' => 2, 'continued' => false, 'references' => ['R-4', 'R-2']],
        ['label' => $noValue, 'count' => 1, 'continued' => false, 'references' => ['R-1']],
    ])->and(listedReferences($user, $property, ['group_by' => $groupBy, 'sort' => '-reference']))->toBe(['R-3', 'R-4', 'R-2', 'R-1']);
})->with([
    'company' => ['company', 'company_id', Company::class, 'No company'],
    'market segment' => ['market_segment', 'market_segment_id', MarketSegment::class, 'No market segment'],
    'sales person' => ['sales_person', 'sales_person_id', User::class, 'No sales person'],
]);

test('the list groups by source, also a deleted one', function () {
    [$user, $property] = listOwner();
    $walkIn = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Walk-in desk']);
    $agent = BookingSource::factory()->create(['property_id' => $property->id, 'name' => 'Agent']);
    listReservation($property, ['reference' => 'R-1', 'booking_source_id' => $walkIn->id]);
    listReservation($property, ['reference' => 'R-2', 'booking_source_id' => $agent->id]);
    $agent->delete();

    expect(array_column(listedGroups($user, $property, ['group_by' => 'source']), 'label'))->toBe(['Agent', 'Walk-in desk']);
});

test('the list groups by status in the order of the enum', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['reference' => 'R-1', 'status' => ReservationStatus::Cancelled]);
    listReservation($property, ['reference' => 'R-2', 'status' => ReservationStatus::InHouse]);
    listReservation($property, ['reference' => 'R-3', 'status' => ReservationStatus::Confirmed]);

    expect(array_column(listedGroups($user, $property, ['group_by' => 'status']), 'references'))->toBe([['R-3'], ['R-2'], ['R-1']]);
});

test('arrival date groups run earliest first, and latest first when the list sorts by arrival that way', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['reference' => 'R-1'], [['arrival_date' => '2026-10-13']]);
    listReservation($property, ['reference' => 'R-2'], [['arrival_date' => '2026-10-12']]);

    expect(array_column(listedGroups($user, $property, ['group_by' => 'arrival_date', 'sort' => 'reference']), 'label'))->toBe(['12 Oct 2026', '13 Oct 2026'])
        ->and(array_column(listedGroups($user, $property, ['group_by' => 'arrival_date', 'sort' => '-arrival']), 'label'))->toBe(['13 Oct 2026', '12 Oct 2026']);
});

test('balance groups put owing first, and a deposit held or no folio under nothing owing', function () {
    [$user, $property] = listOwner();
    $balance = function (Reservation $reservation, string $amount): void {
        $folio = Folio::factory()->create(['property_id' => $reservation->property_id, 'reservation_id' => $reservation->id]);
        FolioLine::factory()->create(['folio_id' => $folio->id, 'amount' => $amount]);
    };
    listReservation($property, ['reference' => 'R-1']);
    $balance(listReservation($property, ['reference' => 'R-2']), '-50.00');
    $balance(listReservation($property, ['reference' => 'R-3']), '80.00');

    expect(listedGroups($user, $property, ['group_by' => 'balance', 'sort' => 'reference']))->toBe([
        ['label' => 'Owing', 'count' => 1, 'continued' => false, 'references' => ['R-3']],
        ['label' => 'Nothing owing', 'count' => 2, 'continued' => false, 'references' => ['R-1', 'R-2']],
    ]);
});

test('a group that runs onto the next page is continued there with its whole count', function () {
    [$user, $property] = listOwner();
    $company = Company::factory()->create(['property_id' => $property->id, 'name' => 'Acme']);

    foreach (range(1, 25) as $number) {
        listReservation($property, ['company_id' => $company->id]);
    }

    listReservation($property, ['reference' => 'R-LAST', 'company_id' => null]);
    $first = listedGroups($user, $property, ['group_by' => 'company']);
    $second = listedGroups($user, $property, ['group_by' => 'company', 'page' => 2]);

    expect($first)->toHaveCount(1)
        ->and($first[0]['count'])->toBe(25)
        ->and($first[0]['continued'])->toBeFalse()
        ->and(array_map(fn (array $group): array => [$group['label'], $group['count'], $group['continued'], count($group['references'])], $second))->toBe([
            ['Acme', 25, true, 1],
            ['No company', 1, false, 1],
        ]);
});

test('the headings count only the filtered reservations of the property, and an unknown group_by or property is none', function () {
    [$user, $property] = listOwner();
    listReservation($property, ['reference' => 'R-1', 'status' => ReservationStatus::Confirmed]);
    listReservation($property, ['reference' => 'R-2', 'status' => ReservationStatus::Cancelled]);
    listReservation(Property::factory()->create(), ['status' => ReservationStatus::Confirmed]);

    expect(listedGroups($user, $property, ['group_by' => 'status', 'filter' => ['statuses' => 'confirmed']]))->toBe([
        ['label' => ReservationStatus::Confirmed->label(), 'count' => 1, 'continued' => false, 'references' => ['R-1']],
    ])
        ->and(listedGroups($user, $property, ['group_by' => 'nope']))->toBe([])
        ->and(listedGroups($user, $property, ['group_by' => 'property']))->toBe([])
        ->and(listedGroups($user, $property, ['group_by' => ['status']]))->toBe([])
        ->and(listedGroups($user, $property, []))->toBe([]);
});
