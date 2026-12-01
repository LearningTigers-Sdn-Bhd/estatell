<?php

use App\Enums\FacilityBookedBy;
use App\Enums\FacilityRateBasis;
use App\Models\Event;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\UnitNight;
use App\Models\User;

require_once __DIR__.'/EventSetup.php';

/**
 * The event setup with an event on 15 Oct 2026, a reservation of one unit in Room 12 from 14 to 16 Oct, the Night
 * Walk (by person, 20 places, 40.00 each) and the Riverside Hall (by item, after the Night Walk in the settings order).
 *
 * @return array{property: Property, owner: User, event: Event, eventFolio: Folio, reservation: Reservation, reservationFolio: Folio, walk: Facility, hall: Facility}
 */
function facilityReportSetup(): array
{
    ['property' => $property, 'owner' => $owner] = eventSetup();
    [$event, $eventFolio] = makeEvent($property, $owner, ['name' => 'Borneo Trails group', 'starts_on' => '2026-10-15', 'ends_on' => '2026-10-15']);
    $reservation = Reservation::factory()->create(['property_id' => $property->id]);
    $unit = ReservationUnit::factory()->for($reservation)->withNights()->create(['arrival_date' => '2026-10-14', 'departure_date' => '2026-10-16']);
    $room = Room::factory()->create(['property_id' => $property->id, 'room_type_id' => $unit->room_type_id, 'number' => '12']);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['room_id' => $room->id]);
    $reservationFolio = Folio::factory()->master()->create(['property_id' => $property->id, 'reservation_id' => $reservation->id]);
    $walk = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Night Walk', 'booked_by' => FacilityBookedBy::Person, 'rate_basis' => FacilityRateBasis::Each, 'capacity' => 20, 'position' => 1]);
    $hall = Facility::factory()->create(['property_id' => $property->id, 'name' => 'Riverside Hall', 'position' => 2]);

    return compact('property', 'owner', 'event', 'eventFolio', 'reservation', 'reservationFolio', 'walk', 'hall');
}

/**
 * @param  array<string, mixed>  $attributes
 */
function facilityReportBooking(array $setup, Facility $facility, bool $forEvent, array $attributes = []): FacilityBooking
{
    return FacilityBooking::factory()->create([
        'property_id' => $setup['property']->id,
        'facility_id' => $facility->id,
        'event_id' => $forEvent ? $setup['event']->id : null,
        'reservation_id' => $forEvent ? null : $setup['reservation']->id,
        'folio_id' => $forEvent ? $setup['eventFolio']->id : $setup['reservationFolio']->id,
        'booking_date' => '2026-10-15',
        'starts_at' => '20:00',
        'ends_at' => '22:00',
        'unit_amount' => '40.00',
        ...$attributes,
    ]);
}
