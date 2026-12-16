<?php

use App\Actions\Facilities\BookFacility;
use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Data\Facilities\FacilityBookingInputData;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/EventSetup.php';

/**
 * The event setup (Facilities on, business date 14 Oct 2026), a room type with rates for 20 days, a reservation with
 * one Confirmed unit from 15 to 18 Oct (or `$units` of them), its Master folio, a Unit folio for the first unit, and a
 * River cruise for one.
 *
 * @return array{property: Property, owner: User, reservation: Reservation, units: list<ReservationUnit>, master: Folio, unitFolio: Folio, cruise: Facility, roomType: RoomType, plan: RatePlan}
 */
function followStaySetup(int $units = 1, string $arrival = '2026-10-15', string $departure = '2026-10-18'): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();

    $roomType = RoomType::factory()->for($property)->create();
    $rooms = Room::factory()->count($units)->for($property)->create(['room_type_id' => $roomType->id]);
    $plan = RatePlan::factory()->for($property)->create();
    $plan->roomTypes()->attach($roomType);

    for ($day = -2; $day < 20; $day++) {
        Rate::factory()->create(['rate_plan_id' => $plan->id, 'room_type_id' => $roomType->id, 'date' => today()->addDays($day)->toDateString(), 'amount' => '120.00']);
    }

    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $made = [];

    foreach ($rooms as $room) {
        $unit = ReservationUnit::factory()->for($reservation)->withNights()->create([
            'room_type_id' => $roomType->id,
            'rate_plan_id' => $plan->id,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
        ]);
        $unit->nights()->update(['room_id' => $room->id]);
        $made[] = $unit;
    }

    $master = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $unitFolio = Folio::factory()->forUnit($made[0])->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $cruise = Facility::factory()->create(['property_id' => $property->id, 'name' => 'River cruise']);

    return ['property' => $property, 'owner' => $owner, 'reservation' => $reservation, 'units' => $made, 'master' => $master, 'unitFolio' => $unitFolio, 'cruise' => $cruise, 'roomType' => $roomType, 'plan' => $plan];
}

function followStayBook(User $owner, Reservation $reservation, Facility $facility, Folio $folio, string $date): FacilityBooking
{
    $result = app(BookFacility::class)->forReservation($owner, $reservation, new FacilityBookingInputData(
        facilityId: $facility->id,
        bookingDate: $date,
        startsAt: '09:00',
        endsAt: '11:00',
        quantity: 1,
        unitAmount: null,
        notes: null,
        chargeTo: 'f'.$folio->id,
    ));

    expect($result->refusal)->toBeNull();

    return $result->booking;
}

test('moving a stay later moves its activity bookings by the same days and logs it', function () {
    $setup = followStaySetup();
    $onUnit = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $onMaster = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']), $setup['master'], '2026-10-17');

    $result = app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0], CarbonImmutable::parse('2026-10-18'), CarbonImmutable::parse('2026-10-21'));

    expect($result->isRefused())->toBeFalse()
        ->and($onUnit->fresh()->booking_date->toDateString())->toBe('2026-10-19')
        ->and($onMaster->fresh()->booking_date->toDateString())->toBe('2026-10-20')
        ->and($result->facilityBookings->moved)->toBe(2)
        ->and($result->facilityBookings->kept)->toBe([])
        ->and(Activity::query()->where('event', 'facility_bookings.moved')->sole()->properties['bookings'])->toHaveCount(2);
});

test('moving the arrival earlier moves the bookings earlier, and a departure-only change moves none', function () {
    $setup = followStaySetup();
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');

    app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0], CarbonImmutable::parse('2026-10-15'), CarbonImmutable::parse('2026-10-20'));

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-16');

    app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0]->fresh(), CarbonImmutable::parse('2026-10-14'), CarbonImmutable::parse('2026-10-20'));

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and(Activity::query()->where('event', 'facility_bookings.moved')->count())->toBe(1);
});

test('a booking already on the folio, or whose new date is full, stays on its date and is named', function () {
    $setup = followStaySetup();
    $posted = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-15');
    FolioLine::factory()->create(['folio_id' => $setup['unitFolio']->id, 'idempotency_key' => 'facility:'.$posted->id]);

    $walk = Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']);
    $full = followStayBook($setup['owner'], $setup['reservation'], $walk, $setup['unitFolio'], '2026-10-16');
    $other = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    ReservationUnit::factory()->for($other)->create(['arrival_date' => '2026-10-18', 'departure_date' => '2026-10-20']);
    followStayBook($setup['owner'], $other, $walk, Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $other->id]), '2026-10-19');

    $result = app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0], CarbonImmutable::parse('2026-10-18'), CarbonImmutable::parse('2026-10-21'));

    expect($result->isRefused())->toBeFalse()
        ->and($posted->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and($full->fresh()->booking_date->toDateString())->toBe('2026-10-16')
        ->and($result->facilityBookings->moved)->toBe(0)
        ->and($result->facilityBookings->kept)->toBe(['River cruise · 15 Oct', 'Night walk · 16 Oct']);
});

test('the Change dates toast warns about bookings that stayed on their date', function () {
    $setup = followStaySetup();
    followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $posted = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']), $setup['unitFolio'], '2026-10-15');
    FolioLine::factory()->create(['folio_id' => $setup['unitFolio']->id, 'idempotency_key' => 'facility:'.$posted->id]);

    $this->actingAs($setup['owner'])
        ->put(route('reservations.units.dates', ['property' => $setup['property'], 'reservation' => $setup['reservation'], 'unit' => $setup['units'][0]]), [
            'arrival_date' => '2026-10-18',
            'departure_date' => '2026-10-21',
        ])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'warning')
        ->assertInertiaFlash('toast.message', 'Dates changed. 1 activity booking moved with the stay. Check these, they stayed on their date: Night walk · 15 Oct.');
});

test('a group date change moves each unit\'s bookings once, and the whole-reservation bookings once', function () {
    $setup = followStaySetup(units: 2);
    $onFirst = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $secondFolio = Folio::factory()->forUnit($setup['units'][1])->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id]);
    $onSecond = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id]), $secondFolio, '2026-10-16');
    $onMaster = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id]), $setup['master'], '2026-10-17');

    $result = app(ChangeGroupDates::class)($setup['owner'], $setup['reservation'], [$setup['units'][0]->id, $setup['units'][1]->id], CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-23'));

    expect($result->isRefused())->toBeFalse()
        ->and($onFirst->fresh()->booking_date->toDateString())->toBe('2026-10-21')
        ->and($onSecond->fresh()->booking_date->toDateString())->toBe('2026-10-21')
        ->and($onMaster->fresh()->booking_date->toDateString())->toBe('2026-10-22')
        ->and($result->facilityBookings->moved)->toBe(3);
});

test('a guest who came earlier keeps the activities they booked', function () {
    $setup = followStaySetup(arrival: '2026-10-14', departure: '2026-10-17');
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-15');

    $result = app(ChangeUnitDates::class)($setup['owner'], $setup['units'][0], CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-17'), allowArrivedEarlier: true);

    expect($result->isRefused())->toBeFalse()
        ->and($booking->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and($result->facilityBookings->moved)->toBe(0);
});
