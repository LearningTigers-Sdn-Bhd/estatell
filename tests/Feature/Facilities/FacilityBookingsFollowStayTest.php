<?php

use App\Actions\FrontDesk\ChangeGroupDates;
use App\Actions\FrontDesk\ChangeUnitDates;
use App\Enums\FacilityBookingStatus;
use App\Enums\UnitStatus;
use App\Models\Facility;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\GroupDatesPreview;
use App\Services\Reservations\UnitActionPreview;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/StayChangeSetup.php';

function followStayChange(array $setup, string $arrival, string $departure, int $unit = 0, bool $arrivedEarlier = false)
{
    return app(ChangeUnitDates::class)($setup['owner'], $setup['units'][$unit]->fresh(), CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure), allowArrivedEarlier: $arrivedEarlier);
}

test('moving a stay later moves its activity bookings by the same days and logs it', function () {
    $setup = followStaySetup();
    $onUnit = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $onMaster = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']), $setup['master'], '2026-10-17');

    $result = followStayChange($setup, '2026-10-18', '2026-10-21');

    expect($result->isRefused())->toBeFalse()
        ->and($onUnit->fresh()->booking_date->toDateString())->toBe('2026-10-19')
        ->and($onMaster->fresh()->booking_date->toDateString())->toBe('2026-10-20')
        ->and($result->stayEffects->facilityBookings->moved)->toBe(2)
        ->and($result->stayEffects->needsCheck())->toBeFalse()
        ->and(Activity::query()->where('event', 'facility_bookings.moved')->sole()->properties['bookings'])->toHaveCount(2);
});

test('moving the arrival earlier moves the bookings earlier, and a longer departure moves none', function () {
    $setup = followStaySetup();
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');

    followStayChange($setup, '2026-10-15', '2026-10-20');

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-16');

    followStayChange($setup, '2026-10-14', '2026-10-20');

    expect($booking->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and(Activity::query()->where('event', 'facility_bookings.moved')->count())->toBe(1);
});

test('two bookings on a facility for one move together, each into the slot the other leaves', function () {
    $setup = followStaySetup();
    $first = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-15');
    $second = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');

    $result = followStayChange($setup, '2026-10-16', '2026-10-19');

    expect($result->stayEffects->facilityBookings->moved)->toBe(2)
        ->and($first->fresh()->booking_date->toDateString())->toBe('2026-10-16')
        ->and($second->fresh()->booking_date->toDateString())->toBe('2026-10-17');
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

    $result = followStayChange($setup, '2026-10-18', '2026-10-21');

    expect($result->isRefused())->toBeFalse()
        ->and($posted->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and($full->fresh()->booking_date->toDateString())->toBe('2026-10-16')
        ->and($result->stayEffects->facilityBookings->moved)->toBe(0)
        ->and($result->stayEffects->facilityBookings->kept)->toBe(['River cruise · 15 Oct', 'Night walk · 16 Oct']);
});

test('a shorter stay cancels the unposted bookings after the new departure and keeps a posted one', function () {
    $setup = followStaySetup();
    $later = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-17');
    $walk = Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Night walk']);
    $posted = followStayBook($setup['owner'], $setup['reservation'], $walk, $setup['unitFolio'], '2026-10-18');
    FolioLine::factory()->create(['folio_id' => $setup['unitFolio']->id, 'idempotency_key' => 'facility:'.$posted->id]);
    $inside = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id]), $setup['unitFolio'], '2026-10-16');

    $result = followStayChange($setup, '2026-10-15', '2026-10-16');

    expect($result->isRefused())->toBeFalse()
        ->and($later->fresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and($later->fresh()->cancelled_by)->toBe($setup['owner']->id)
        ->and($posted->fresh()->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($inside->fresh()->status)->toBe(FacilityBookingStatus::Confirmed)
        ->and($result->stayEffects->facilityBookings->cancelled)->toBe(['River cruise · 17 Oct'])
        ->and($result->stayEffects->facilityBookings->kept)->toBe(['Night walk · 18 Oct'])
        ->and(Activity::query()->where('event', 'facility_bookings.cancelled')->sole()->properties['facility_booking_ids'])->toBe([$later->id]);
});

test('an in-house guest leaving early has the later bookings cancelled, and a booking made after the old departure stays', function () {
    $setup = followStaySetup(arrival: '2026-10-13', departure: '2026-10-17');
    $setup['units'][0]->forceFill(['status' => UnitStatus::CheckedIn, 'checked_in_at' => now()->subDay()])->save();
    $later = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    $afterStay = followStayBook($setup['owner'], $setup['reservation'], Facility::factory()->create(['property_id' => $setup['property']->id]), $setup['unitFolio'], '2026-10-19');

    $result = followStayChange($setup, '2026-10-13', '2026-10-14');

    expect($result->refusal)->toBeNull()
        ->and($later->fresh()->status)->toBe(FacilityBookingStatus::Cancelled)
        ->and($afterStay->fresh()->status)->toBe(FacilityBookingStatus::Confirmed);
});

test('the Change dates toast warns about bookings that stayed or were cancelled', function () {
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
        ->assertInertiaFlash('toast.message', 'Dates changed. 1 activity or add-on moved with the stay. Check these, they stayed on their date: Night walk · 15 Oct.');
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
        ->and($result->stayEffects->facilityBookings->moved)->toBe(3);
});

test('a group made shorter cancels a whole-reservation booking once the last unit leaves before it', function () {
    $setup = followStaySetup(units: 2);
    $onMaster = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['master'], '2026-10-17');

    followStayChange($setup, '2026-10-15', '2026-10-16');

    expect($onMaster->fresh()->status)->toBe(FacilityBookingStatus::Confirmed);

    followStayChange($setup, '2026-10-15', '2026-10-16', unit: 1);

    expect($onMaster->fresh()->status)->toBe(FacilityBookingStatus::Cancelled);
});

test('a guest who came earlier keeps the activities they booked', function () {
    $setup = followStaySetup(arrival: '2026-10-14', departure: '2026-10-17');
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-15');

    $result = followStayChange($setup, '2026-10-13', '2026-10-17', arrivedEarlier: true);

    expect($result->isRefused())->toBeFalse()
        ->and($booking->fresh()->booking_date->toDateString())->toBe('2026-10-15')
        ->and($result->stayEffects->facilityBookings->moved)->toBe(0);
});

test('the Change dates previews list what happens to the bookings and add-ons, and write nothing', function () {
    $setup = followStaySetup(units: 2);
    $booking = followStayBook($setup['owner'], $setup['reservation'], $setup['cruise'], $setup['unitFolio'], '2026-10-16');
    followStayAddOn($setup['units'][0], 'Birthday cake', '2026-10-17');

    $unit = app(UnitActionPreview::class)->dates($setup['units'][0], CarbonImmutable::parse('2026-10-18'), CarbonImmutable::parse('2026-10-20'));
    $group = app(GroupDatesPreview::class)->preview($setup['reservation'], [$setup['units'][0]->id, $setup['units'][1]->id], CarbonImmutable::parse('2026-10-16'), CarbonImmutable::parse('2026-10-19'));

    expect(array_column($unit->stayEffects, 'line'))->toBe(['River cruise · 16 Oct moves to 19 Oct', 'Birthday cake · 17 Oct moves to 20 Oct'])
        ->and(array_column($group->stayEffects, 'line'))->toBe(['River cruise · 16 Oct moves to 17 Oct', 'Birthday cake · 17 Oct moves to 18 Oct'])
        ->and($unit->stayEffects[0]->editable)->toBeFalse()
        ->and($unit->stayEffects[1]->only('kind', 'to', 'earliest', 'latest')->toArray())->toBe(['kind' => 'add_on', 'to' => '2026-10-20', 'earliest' => '2026-10-18', 'latest' => '2026-10-20'])
        ->and($booking->fresh()->booking_date->toDateString())->toBe('2026-10-16');
});
