<?php

namespace Database\Seeders;

use App\Actions\Facilities\BookFacility;
use App\Actions\Facilities\BookWalkIn;
use App\Actions\Transfers\AssignActivityTrip;
use App\Data\Facilities\FacilityBookingInputData;
use App\Data\Transfers\VanRunData;
use App\Enums\FacilityBookingStatus;
use App\Enums\FacilityKind;
use App\Enums\UnitStatus;
use App\Http\Requests\Guests\GuestProfileRules;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\TransportCrewMember;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Facilities\ReservationChargeTo;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo activity trips at the Tanini lodge (ES2112): the Sightseeing van needs a van, and three booked sessions show on
 * the Transfers page.
 *
 * - 17 Dec 08:30–12:30: two in-house rooms, on the Lodge van with Ali.
 * - 19 Dec 08:30–12:30: two in-house rooms, no van yet (it shows "No van yet").
 * - 19 Dec 13:00–17:00: a walk-in family of three (a non-room reservation), on the Lodge 4x4 with Rahman.
 *
 * The rooms are the lodge's first live reservations staying that night. Run it after DemoTaniniSeeder (and
 * DemoTransferPartsSeeder for the vans and drivers): `php artisan db:seed --class=DemoActivityTripsSeeder`. It refuses
 * production, and a second run books nothing again. See docs/24-transportation/12-activity-trips.md.
 */
class DemoActivityTripsSeeder extends Seeder
{
    private const string ACTIVITY = 'Sightseeing van';

    private Property $lodge;

    private User $owner;

    private Facility $sightseeing;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoActivityTripsSeeder writes demo data and never runs in production.');
        }

        $this->lodge = Property::query()->where('code', 'ES2112')->firstOrFail();
        setPermissionsTeamId($this->lodge->id);
        $role = Role::query()->where('property_id', $this->lodge->id)->where('name', 'Owner')->firstOrFail();
        $this->owner = User::query()->whereHas('roles', fn ($query) => $query->whereKey($role->id))->firstOrFail();
        $this->sightseeing = Facility::query()
            ->where('property_id', $this->lodge->id)
            ->where('kind', FacilityKind::Activity)
            ->where('name', self::ACTIVITY)
            ->firstOrFail();
        $this->sightseeing->update(['needs_van' => true]);

        $first = CarbonImmutable::parse('2026-12-17');
        $second = CarbonImmutable::parse('2026-12-19');

        foreach ($this->staying($first) as $reservation) {
            $this->bookRoom($reservation, $first, '08:30', '12:30');
        }

        foreach ($this->staying($second) as $reservation) {
            $this->bookRoom($reservation, $second, '08:30', '12:30');
        }

        $this->bookWalkIn($second, '13:00', '17:00', 'Chen family', '+60128889999', 3);

        $this->putOnVan($first, '08:30', '12:30', 'Lodge van', 'Ali');
        $this->putOnVan($second, '13:00', '17:00', 'Lodge 4x4', 'Rahman');
    }

    /**
     * The lodge's first two live reservations staying the night of the date.
     *
     * @return list<Reservation>
     */
    private function staying(CarbonImmutable $date): array
    {
        return array_values(Reservation::query()
            ->where('property_id', $this->lodge->id)
            ->whereHas('units', fn ($unit) => $unit
                ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
                ->whereDate('arrival_date', '<=', $date)
                ->whereDate('departure_date', '>', $date))
            ->with(['units' => fn ($unit) => $unit->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])])
            ->orderBy('id')
            ->limit(2)
            ->get()
            ->all());
    }

    private function bookRoom(Reservation $reservation, CarbonImmutable $date, string $startsAt, string $endsAt): void
    {
        $booked = FacilityBooking::query()
            ->where('facility_id', $this->sightseeing->id)
            ->where('reservation_id', $reservation->id)
            ->whereDate('booking_date', $date)
            ->where('starts_at', $startsAt.':00')
            ->where('status', '!=', FacilityBookingStatus::Cancelled->value)
            ->exists();

        if ($booked) {
            return;
        }

        $people = max(1, (int) $reservation->units->sum(fn ($unit): int => $unit->adults + $unit->children));
        $input = $this->input($date, $startsAt, $endsAt, $people);
        $input->chargeTo = app(ReservationChargeTo::class)->defaultFor($reservation, $this->sightseeing);
        $result = app(BookFacility::class)->forReservation($this->owner, $reservation, $input);

        if ($result->isRefused()) {
            throw new RuntimeException("Could not book {$reservation->reference} on the ".self::ACTIVITY.": {$result->refusal}.");
        }
    }

    private function bookWalkIn(CarbonImmutable $date, string $startsAt, string $endsAt, string $name, string $phone, int $people): void
    {
        $booked = FacilityBooking::query()
            ->where('facility_id', $this->sightseeing->id)
            ->whereDate('booking_date', $date)
            ->where('starts_at', $startsAt.':00')
            ->where('status', '!=', FacilityBookingStatus::Cancelled->value)
            ->whereHas('event', fn ($event) => $event->where('name', $name))
            ->exists();

        if ($booked) {
            return;
        }

        $result = app(BookWalkIn::class)($this->lodge, $this->owner, GuestProfileRules::attributes(['full_name' => $name, 'phone' => $phone], 'MY'), $this->input($date, $startsAt, $endsAt, $people));

        if ($result->event === null) {
            throw new RuntimeException("Could not book the {$name} walk-in on the ".self::ACTIVITY.'.');
        }
    }

    private function input(CarbonImmutable $date, string $startsAt, string $endsAt, int $people): FacilityBookingInputData
    {
        return new FacilityBookingInputData(
            facilityId: $this->sightseeing->id,
            bookingDate: $date->toDateString(),
            startsAt: $startsAt,
            endsAt: $endsAt,
            quantity: $people,
            unitAmount: $this->sightseeing->loadMissing('chargeItem')->chargeItem?->default_amount,
            notes: null,
        );
    }

    /** Puts the session on the van with the driver, when both are set up. */
    private function putOnVan(CarbonImmutable $date, string $startsAt, string $endsAt, string $vehicleName, string $driverName): void
    {
        $vehicle = TransportVehicle::query()->where('property_id', $this->lodge->id)->where('name', $vehicleName)->first();
        $driver = TransportCrewMember::query()->where('property_id', $this->lodge->id)->where('name', $driverName)->first();

        if ($vehicle === null || $driver === null) {
            $this->command?->warn("{$vehicleName} or {$driverName} is not set up: the {$startsAt} trip on {$date->toDateString()} has no van yet.");

            return;
        }

        $result = app(AssignActivityTrip::class)($this->owner, $this->lodge, $this->sightseeing->id, $date, $startsAt, $endsAt, new VanRunData(
            vehicleId: $vehicle->id,
            driverId: $driver->id,
            guideId: null,
            pickupTime: null,
        ));

        if ($result->isRefused()) {
            throw new RuntimeException("Could not put the {$startsAt} trip on {$vehicleName}: {$result->refusal}.");
        }
    }
}
