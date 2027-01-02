<?php

use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Packages\AddTripStay;
use App\Actions\Packages\CancelDayTrip;
use App\Actions\Reservations\ReservationResult;
use App\Actions\Reservations\UpdateReservationCompany;
use App\Data\Packages\AddTripStayData;
use App\Enums\CompanyAccess;
use App\Enums\CompanyMarket;
use App\Enums\CompanyRateMarket;
use App\Enums\CompanyStatus;
use App\Models\Company;
use App\Models\Event;
use App\Models\FacilityBooking;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Services\Packages\TripCompanyRates;
use Carbon\CarbonImmutable;

require_once __DIR__.'/../Support/DayTripSetup.php';

/**
 * `dayTripSetup()` with an agent on the Sepilok booking, the same agent in Kinabatangan's own records, and
 * Kinabatangan's tour and TK02 sold only to its record.
 *
 * @param  array<string, mixed>  $here  Of the agent at Sepilok.
 * @param  array<string, mixed>  $there  Of its record at Kinabatangan.
 * @return array<string, mixed>
 */
function agentTripSetup(array $here = [], array $there = []): array
{
    $setup = dayTripSetup();
    $agent = Company::factory()->for($setup['sepilok'])->create(['name' => 'Borneo Eco Tours', ...$here]);
    $record = Company::factory()->for($setup['kinabatangan'])->create(['name' => 'Borneo Eco Tours', ...$there]);
    $setup['reservation']->forceFill(['company_id' => $agent->id])->save();

    foreach (['tour', 'tk02'] as $plan) {
        $setup[$plan]->forceFill(['company_access' => CompanyAccess::Selected])->save();
        $setup[$plan]->companies()->attach($record, ['at_desk' => true, 'in_portal' => false]);
    }

    return [...$setup, 'agent' => $agent, 'record' => $record];
}

test('an agent takes its tour at another lodge, where its guest does not stay', function () {
    $setup = agentTripSetup();

    $result = addDayTrip($setup);

    expect($result->refusal)->toBeNull()
        ->and($result->event->payer_company_id)->toBeNull()
        ->and($result->event->payerGuest->full_name)->toBe('Anna Weber');
});

test('the agent is found in the other lodge\'s records by its numbers, or by its name', function (array $here, array $there, bool $same) {
    $setup = agentTripSetup($here, $there);

    expect(addDayTrip($setup)->refusal)->toBe($same ? null : FacilityBookingResult::REFUSAL_TOUR_NOT_FOR_COMPANY)
        ->and(Event::query()->count())->toBe($same ? 1 : 0);
})->with([
    'the name in other letters and spaces' => [[], ['name' => 'BORNEO  Eco tours '], true],
    'the same TIN under another name' => [['tin' => 'C 1234567890'], ['name' => 'BET Holidays', 'tin' => 'c1234567890'], true],
    'the same registration number under another name' => [['brn' => '202001-000001'], ['name' => 'BET Holidays', 'brn' => '202001000001'], true],
    'the same name with a number on one side only' => [['tin' => 'C1234567890'], [], true],
    'the same name with another TIN' => [['tin' => 'C1234567890'], ['tin' => 'C9999999999'], false],
    'another name and no numbers' => [[], ['name' => 'Sandakan Holidays'], false],
    'a record the lodge suspended' => [[], ['status' => CompanyStatus::Suspended], false],
]);

test('an agent tour stays closed to a guest with no agent', function () {
    $setup = agentTripSetup();
    $setup['reservation']->forceFill(['company_id' => null])->save();

    expect(addDayTrip($setup)->refusal)->toBe(FacilityBookingResult::REFUSAL_TOUR_NOT_FOR_COMPANY);
});

test('an All companies tour takes an agent the lodge does not know, in its market, but not one it suspended', function (array $there, CompanyRateMarket $market, bool $allowed) {
    $setup = agentTripSetup(['market' => CompanyMarket::Local], $there);
    $setup['tour']->forceFill(['company_access' => CompanyAccess::All, 'company_at_desk' => true, 'company_market' => $market])->save();

    expect(addDayTrip($setup)->isRefused())->toBe(! $allowed);
})->with([
    'not known, any market' => [['name' => 'Sandakan Holidays'], CompanyRateMarket::All, true],
    'not known, its own market' => [['name' => 'Sandakan Holidays'], CompanyRateMarket::Local, true],
    'not known, the other market' => [['name' => 'Sandakan Holidays'], CompanyRateMarket::International, false],
    'known there in the other market' => [['market' => CompanyMarket::International], CompanyRateMarket::Local, false],
    'suspended there' => [['status' => CompanyStatus::Suspended], CompanyRateMarket::All, false],
]);

test('the lists offer exactly what the server books, for every agent', function () {
    $setup = agentTripSetup();
    Company::factory()->for($setup['sepilok'])->create(['name' => 'Another Agent']);
    Company::factory()->for($setup['sepilok'])->create(['name' => 'Unknown There', 'market' => CompanyMarket::International]);
    Company::factory()->for($setup['kinabatangan'])->create(['name' => 'Another Agent', 'status' => CompanyStatus::Suspended]);
    $rates = app(TripCompanyRates::class);
    $agents = Company::query()->where('property_id', $setup['sepilok']->id)->get();

    foreach ([CompanyAccess::Selected, CompanyAccess::All] as $access) {
        foreach (CompanyRateMarket::cases() as $market) {
            $setup['tour']->forceFill(['company_access' => $access, 'company_market' => $market])->save();
            $plan = RatePlan::query()->with('companies')->findOrFail($setup['tour']->id);
            $offered = $rates->openTo($plan, $rates->companiesAt($setup['sepilok'], $setup['kinabatangan']));

            foreach ($agents as $agent) {
                $setup['reservation']->forceFill(['company_id' => $agent->id])->save();

                expect(addDayTrip($setup, $setup['reservation']->fresh())->isRefused())->toBe(! in_array($agent->id, $offered, true));
                Event::query()->update(['status' => 'cancelled']);
                FacilityBooking::query()->update(['status' => 'cancelled']);
            }
        }
    }
});

test('the New trip page lists the agents of an agent tour and room plan of another lodge, and books both', function () {
    $setup = agentTripSetup();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['sepilok']->code))
        ->assertInertia(fn ($page) => $page
            ->where('dayTripLodges.0.tours.0.companyIds', [$setup['agent']->id])
            ->where('lodges.1.ratePlans', fn ($plans): bool => $plans->where('name', 'TK02 Sandakan Nature Safari')->map(fn ($plan): array => [$plan['companyAccess'], $plan['companyIds']])->values()->all() === [['selected', [$setup['agent']->id]]]));

    $data = tripData($setup);
    $data->companyId = $setup['agent']->id;
    $trip = bookTrip($setup, $data);

    expect($trip->refusal)->toBeNull()
        ->and($trip->lead->company_id)->toBe($setup['agent']->id)
        ->and($trip->stays[0]->company_id)->toBeNull()
        ->and(stayTotal($trip->stays[0]))->toBe('1400.00')
        ->and(bookTrip($setup, tripData($setup))->refusal)->toBe(ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY);
});

test('a tour or room plan open to none of this lodge\'s agents is not listed', function () {
    $setup = agentTripSetup([], ['name' => 'Sandakan Holidays']);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['sepilok']->code))
        ->assertInertia(fn ($page) => $page
            ->has('dayTripLodges', 0)
            ->where('lodges.1.ratePlans', fn ($plans): bool => $plans->where('name', 'TK02 Sandakan Nature Safari')->isEmpty()));
});

test('the reservation page offers and books an agent plan of another lodge only for its agent', function (bool $agent) {
    $setup = agentTripSetup();

    if (! $agent) {
        $setup['reservation']->forceFill(['company_id' => null])->save();
    }

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn ($page) => $page->reloadOnly('addTripStayOptions', fn ($reload) => $reload
            ->where('addTripStayOptions.lodges.1.ratePlans', fn ($plans): bool => $plans->where('name', 'TK02 Sandakan Nature Safari')->isNotEmpty() === $agent)));

    $result = app(AddTripStay::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new AddTripStayData(
        propertyId: $setup['kinabatangan']->id,
        ratePlanId: $setup['tk02']->id,
        roomTypeId: $setup['roomTypes']['kinabatangan']->id,
        arrivalDate: CarbonImmutable::parse('2026-10-22'),
        departureDate: CarbonImmutable::parse('2026-10-24'),
    ));

    expect($result->refusal)->toBe($agent ? null : ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY);
})->with(['its agent' => true, 'no agent' => false]);

test('the agent of a trip cannot change while another lodge\'s agent rate is on it', function (string $rate) {
    $setup = agentTripSetup();
    $lead = $setup['reservation'];
    $other = Company::factory()->for($setup['sepilok'])->create(['name' => 'Another Agent']);

    if ($rate === 'tour') {
        $event = addDayTrip($setup)->event;
    } else {
        $data = tripData($setup);
        $data->companyId = $setup['agent']->id;
        $lead = bookTrip($setup, $data)->lead;
    }

    $change = fn (?int $companyId): ?string => app(UpdateReservationCompany::class)($setup['manager'], Reservation::query()->findOrFail($lead->id), $companyId)->refusal;

    expect($change($other->id))->toBe(ReservationResult::REFUSAL_COMPANY_TRIP_CONFLICT)
        ->and($change(null))->toBe(ReservationResult::REFUSAL_COMPANY_TRIP_CONFLICT)
        ->and($lead->fresh()->company_id)->toBe($setup['agent']->id);

    if ($rate === 'tour') {
        app(CancelDayTrip::class)($setup['manager'], $setup['sepilok'], $lead->fresh(), $event->id);
        expect($change($other->id))->toBeNull();
    }
})->with(['tour', 'room plan']);
