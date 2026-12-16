<?php

use App\Actions\Facilities\BookFacility;
use App\Data\Facilities\FacilityBookingInputData;
use App\Enums\ChargingUnit;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Models\ChargeItem;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\Property;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\RoomRevenuePolicy;
use App\Models\RoomType;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Models\User;

require_once __DIR__.'/EventSetup.php';

/**
 * The event setup (Facilities on, business date 14 Oct 2026) with a free early departure policy, a room type with
 * rates for 20 days, a reservation with one Confirmed unit from 15 to 18 Oct (or `$units` of them), its Master folio,
 * a Unit folio for the first unit, and a River cruise for one. Used by the stay date change tests of facility bookings
 * and add-ons.
 *
 * @return array{property: Property, owner: User, reservation: Reservation, units: list<ReservationUnit>, master: Folio, unitFolio: Folio, cruise: Facility, roomType: RoomType, plan: RatePlan}
 */
function followStaySetup(int $units = 1, string $arrival = '2026-10-15', string $departure = '2026-10-18'): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();
    TransactionCode::factory()->for($property)->system(SystemTransactionCode::EarlyDepartureRevenue)->create();
    RoomRevenuePolicy::factory()->for($property)->fixed('0.00')->forCode(SystemTransactionCode::EarlyDepartureRevenue, PolicyScope::UnusedNights)->create();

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

/**
 * An unposted add-on of a one-off item on `$date`, as staff add a cake for a day of the stay.
 */
function followStayAddOn(ReservationUnit $unit, string $name, string $date, ChargingUnit $charging = ChargingUnit::PerItem): UnitAddOn
{
    $item = ChargeItem::factory()->create(['property_id' => $unit->property_id, 'name' => $name, 'charging_unit' => $charging, 'default_amount' => '80.00']);

    return $unit->addOns()->create(['charge_item_id' => $item->id, 'quantity' => 1, 'unit_amount' => '80.00', 'service_date' => $date]);
}
