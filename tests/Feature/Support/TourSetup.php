<?php

use App\Data\Facilities\TourInputData;
use App\Enums\AgeBandPricing;
use App\Models\Facility;
use App\Models\PackagePrice;
use App\Models\PropertyAgeGroup;
use App\Models\RatePlan;
use App\Models\RatePlanChildPrice;

require_once __DIR__.'/EventSetup.php';

/**
 * TK07 river day trip on a river boat of 10 places, 16:00–19:00: adults 398 (2 pax) / 344 (3–5), children 318 / 275,
 * infants free, single supplement 288.
 *
 * @return array<string, mixed>
 */
function tourSetup(): array
{
    $setup = eventSetup();
    $property = $setup['property'];
    $boat = Facility::factory()->for($property)->create(['name' => 'River boat', 'capacity' => 10]);
    $plan = RatePlan::factory()->for($property)->package(nights: 0)->create(['name' => 'TK07 Kinabatangan River Day Trip', 'single_supplement' => '288.00', 'tour_facility_id' => $boat->id]);
    $infant = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Infant', 'min_age' => 0, 'max_age' => 3]);
    $child = PropertyAgeGroup::factory()->for($property)->create(['label' => 'Child', 'min_age' => 4, 'max_age' => 12]);
    RatePlanChildPrice::factory()->for($plan)->for($infant, 'ageGroup')->create(['pricing' => AgeBandPricing::Free, 'value' => null]);
    RatePlanChildPrice::factory()->for($plan)->for($child, 'ageGroup')->create(['pricing' => AgeBandPricing::Fixed, 'value' => '318.00']);

    foreach ([[null, 2, '398.00', '318.00'], [3, 5, '344.00', '275.00']] as [$min, $max, $adult, $childAmount]) {
        PackagePrice::factory()->for($plan)->create(['room_type_id' => null, 'arrival_from' => '2026-10-01', 'arrival_to' => '2026-12-31', 'min_pax' => $min, 'max_pax' => $max, 'amount' => $adult])
            ->childAmounts()->create(['property_age_group_id' => $child->id, 'amount' => $childAmount]);
    }

    [$event, $folio] = makeEvent($property, $setup['owner']);

    return [...$setup, 'boat' => $boat, 'plan' => $plan, 'event' => $event, 'folio' => $folio];
}

function tourInput(array $setup, array $overrides = []): TourInputData
{
    return new TourInputData(...['ratePlanId' => $setup['plan']->id, 'tourDate' => '2026-10-20', 'startsAt' => '16:00', 'endsAt' => '19:00', 'adults' => 2, 'childAges' => [8, 2], ...$overrides]);
}
