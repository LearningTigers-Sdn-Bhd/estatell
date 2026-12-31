<?php

use App\Actions\Packages\CreatePackageBooking;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\Packages\PackageBookingData;
use App\Data\Packages\PackageLegInputData;
use App\Data\Packages\PackageLineInputData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewBookingGuestData;
use App\Data\Reservations\NewUnitData;
use App\Models\PackagePrice;
use App\Models\Rate;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\UnitNight;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Database\Factories\BookingSourceFactory;

require_once __DIR__.'/PackageSetup.php';

/**
 * Sepilok sells its glamping room at 200.00 a night; Kinabatangan sells a 2-night package without an itinerary
 * ("TK02") at 700.00 a guest. Both lodges are one company.
 *
 * @return array<string, mixed>
 */
function tripSetup(): array
{
    $setup = packageBookingSetup();
    $roomRate = RatePlan::factory()->for($setup['sepilok'])->create(['name' => 'Room only']);
    $roomRate->roomTypes()->attach($setup['roomTypes']['sepilok']);

    foreach (['2026-10-20', '2026-10-21', '2026-10-22', '2026-10-23'] as $date) {
        Rate::factory()->create(['rate_plan_id' => $roomRate->id, 'room_type_id' => $setup['roomTypes']['sepilok']->id, 'date' => $date, 'amount' => '200.00']);
    }

    $tk02 = RatePlan::factory()->for($setup['kinabatangan'])->package(nights: 2)->create(['name' => 'TK02 Sandakan Nature Safari']);
    $tk02->roomTypes()->attach($setup['roomTypes']['kinabatangan']);
    PackagePrice::factory()->for($tk02)->create(['room_type_id' => $setup['roomTypes']['kinabatangan']->id, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-10-31', 'amount' => '700.00']);

    BookingSourceFactory::directFor($setup['kinabatangan']->id);

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        $setup[$lodge]->forceFill(['legal_name' => 'Nasalis Larvatus Tours Sdn. Bhd.'])->save();
    }

    return [...$setup, 'roomRate' => $roomRate, 'tk02' => $tk02];
}

/**
 * A trip booked from Sepilok: 1 night at Sepilok on its room rate, then TK02 at Kinabatangan.
 *
 * @param  array<string, mixed>  $setup
 * @param  list<PackageLegInputData>|null  $legs
 */
function tripData(array $setup, ?array $legs = null, ?int $packageId = null): PackageBookingData
{
    $line = fn (string $lodge): PackageLineInputData => new PackageLineInputData(roomTypeId: $setup['roomTypes'][$lodge]->id, adults: 2);

    return new PackageBookingData(
        ratePlanId: $packageId,
        bookingSource: BookingSourceFactory::directFor($setup['sepilok']->id),
        legs: $legs ?? [
            new PackageLegInputData(propertyId: $setup['sepilok']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-22'), lines: [$line('sepilok')], ratePlanId: $setup['roomRate']->id),
            new PackageLegInputData(propertyId: $setup['kinabatangan']->id, arrivalDate: CarbonImmutable::parse('2026-10-22'), departureDate: CarbonImmutable::parse('2026-10-24'), lines: [$line('kinabatangan')], ratePlanId: $setup['tk02']->id),
        ],
        guests: [new NewBookingGuestData(profile: ['full_name' => 'Anna Weber', 'nationality_code' => 'DE'], unitIndex: 0)],
        remarks: ['dietary' => 'No pork'],
    );
}

function bookTrip(array $setup, PackageBookingData $data): PackageBookingResult
{
    return app(CreatePackageBooking::class)($setup['manager'], $setup['sepilok'], $data);
}

function stayTotal(Reservation $reservation): string
{
    return (string) BigDecimal::sum('0', ...UnitNight::query()->whereIn('reservation_unit_id', $reservation->units()->pluck('id'))->pluck('amount')->all());
}

/**
 * A plain Sepilok booking in no trip: 21 to 22 Oct on the room rate, 2 adults.
 *
 * @param  array<string, mixed>  $setup
 */
function plainSepilokBooking(array $setup): Reservation
{
    return app(CreateBooking::class)($setup['manager'], $setup['sepilok'], new NewBookingData(
        bookingSource: BookingSourceFactory::directFor($setup['sepilok']->id),
        units: [new NewUnitData(roomTypeId: $setup['roomTypes']['sepilok']->id, ratePlanId: $setup['roomRate']->id, arrivalDate: CarbonImmutable::parse('2026-10-21'), departureDate: CarbonImmutable::parse('2026-10-22'), adults: 2)],
        guests: [new NewBookingGuestData(profile: ['full_name' => 'Anna Weber', 'nationality_code' => 'DE'], unitIndex: 0)],
    ))->reservation;
}
