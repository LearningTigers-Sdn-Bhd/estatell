<?php

use App\Actions\Packages\AddDayTrip;
use App\Actions\Packages\DayTripResult;
use App\Data\Facilities\TourInputData;
use App\Data\Packages\DayTripInputData;
use App\Enums\PaymentMethodType;
use App\Enums\SystemTransactionCode;
use App\Features\Facilities;
use App\Models\Facility;
use App\Models\PackagePrice;
use App\Models\PaymentMethod;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Tax;
use App\Models\TransactionCode;
use Laravel\Pennant\Feature;

require_once __DIR__.'/TripSetup.php';

/**
 * `tripSetup()` with a river day trip sold by Kinabatangan at 300.00 an adult with 8% SST on its boat, and a Cash
 * method and the system codes at both lodges. `reservation` is a guest who stays only at Sepilok, 21 to 22 Oct, 2 adults.
 *
 * @return array<string, mixed>
 */
function dayTripSetup(): array
{
    $setup = tripSetup();
    $kinabatangan = $setup['kinabatangan'];
    Feature::for($kinabatangan)->activate(Facilities::class);
    $boat = Facility::factory()->for($kinabatangan)->create(['name' => 'River boat', 'capacity' => 10]);
    Tax::factory()->for($kinabatangan)->create(['rate' => '8.00', 'is_inclusive' => false])->applicableTransactionCodes()->attach($boat->chargeItem->transaction_code_id);
    $tour = RatePlan::factory()->for($kinabatangan)->package(nights: 0)->create(['name' => 'River Day Trip', 'tour_facility_id' => $boat->id]);
    PackagePrice::factory()->for($tour)->create(['room_type_id' => null, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'amount' => '300.00']);

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        foreach ([SystemTransactionCode::RoomRevenue, SystemTransactionCode::TripSettlement, SystemTransactionCode::DirectBillPayment] as $code) {
            TransactionCode::factory()->system($code)->create(['property_id' => $setup[$lodge]->id]);
        }

        $setup[$lodge.'Cash'] = PaymentMethod::factory()->create(['property_id' => $setup[$lodge]->id, 'name' => 'Cash', 'type' => PaymentMethodType::Cash, 'requires_reference' => false]);
    }

    return [...$setup, 'boat' => $boat, 'tour' => $tour, 'reservation' => plainSepilokBooking($setup)];
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides  Of the tour.
 */
function dayTripInput(array $setup, array $overrides = [], string $lodge = 'kinabatangan'): DayTripInputData
{
    return new DayTripInputData(
        propertyId: $setup[$lodge]->id,
        tour: new TourInputData(...['ratePlanId' => $setup['tour']->id, 'tourDate' => '2026-10-21', 'startsAt' => '16:00', 'endsAt' => '19:00', 'adults' => 2, ...$overrides]),
    );
}

/**
 * @param  array<string, mixed>  $setup
 * @param  array<string, mixed>  $overrides  Of the tour.
 */
function addDayTrip(array $setup, ?Reservation $reservation = null, array $overrides = [], string $actor = 'manager'): DayTripResult
{
    return app(AddDayTrip::class)($setup[$actor], $setup['sepilok'], $reservation ?? $setup['reservation'], dayTripInput($setup, $overrides));
}
