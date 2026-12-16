<?php

use App\Actions\Folio\CloseFolio;
use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\ReopenFolio;
use App\Actions\Packages\AddTripStay;
use App\Actions\Packages\IssueTripInvoice;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Packages\ReopenTripInvoice;
use App\Actions\Packages\TripInvoiceResult;
use App\Data\Packages\AddTripStayData;
use App\Enums\FolioStatus;
use App\Models\Folio;
use App\Models\Reservation;
use App\Models\Trip;
use App\Services\Packages\TripInvoice;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TripSetup.php';

/**
 * A booked trip (Sepilok, then Kinabatangan) with an open Master folio on each stay.
 *
 * @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation, 3: Folio, 4: Folio}
 */
function tiSetup(): array
{
    $setup = tripSetup();
    $result = bookTrip($setup, tripData($setup));
    $sepilokStay = $result->lead->fresh();
    $kinabatanganStay = $result->stays[0]->fresh();

    return [
        $setup,
        $sepilokStay,
        $kinabatanganStay,
        Folio::factory()->master()->create(['property_id' => $setup['sepilok']->id, 'reservation_id' => $sepilokStay->id]),
        Folio::factory()->master()->create(['property_id' => $setup['kinabatangan']->id, 'reservation_id' => $kinabatanganStay->id]),
    ];
}

function tiIssue(array $setup, Reservation $reservation): TripInvoiceResult
{
    return app(IssueTripInvoice::class)($setup['manager'], $setup['sepilok'], $reservation);
}

test('a folio of a trip stay closes without an invoice number of its own', function () {
    [$setup, , , $sepilokFolio, $kinabatanganFolio] = tiSetup();
    $alone = Folio::factory()->master()->create(['property_id' => $setup['sepilok']->id]);

    foreach ([$sepilokFolio, $kinabatanganFolio, $alone] as $folio) {
        expect(app(CloseFolio::class)($setup['manager'], $folio)->isRefused())->toBeFalse();
    }

    expect($sepilokFolio->fresh()->invoice_number)->toBeNull()
        ->and($kinabatanganFolio->fresh()->invoice_number)->toBeNull()
        ->and($alone->fresh()->invoice_number)->not->toBeNull();
});

test('the trip invoice is refused while a folio of the trip is open', function () {
    [$setup, $sepilokStay, , $sepilokFolio, $kinabatanganFolio] = tiSetup();
    app(CloseFolio::class)($setup['manager'], $sepilokFolio);

    $result = tiIssue($setup, $sepilokStay);

    expect($result->refusal)->toBe(TripInvoiceResult::REFUSAL_FOLIOS_OPEN)
        ->and($result->folios)->toBe(['Tanini Kinabatangan · '.$kinabatanganFolio->number])
        ->and(Trip::query()->sole()->invoice_number)->toBeNull();
});

test('the trip invoice takes one number from the trip lodge and covers both lodges', function () {
    [$setup, $sepilokStay, $kinabatanganStay, $sepilokFolio, $kinabatanganFolio] = tiSetup();
    app(CloseFolio::class)($setup['manager'], $sepilokFolio);
    app(CloseFolio::class)($setup['manager'], $kinabatanganFolio);

    $result = tiIssue($setup, $kinabatanganStay);
    $trip = Trip::query()->sole();
    $document = app(TripInvoice::class)->for($trip);

    expect($result->isRefused())->toBeFalse()
        ->and($trip->invoice_number)->not->toBeNull()
        ->and($trip->invoiced_at)->not->toBeNull()
        ->and($document->parts)->toHaveCount(2)
        ->and($document->parts[0]->heading)->toStartWith('Tanini Sepilok · '.$sepilokStay->reference)
        ->and($document->parts[1]->heading)->toStartWith('Tanini Kinabatangan · '.$kinabatanganStay->reference)
        ->and(tiIssue($setup, $sepilokStay)->refusal)->toBe(TripInvoiceResult::REFUSAL_ALREADY_ISSUED)
        ->and(Activity::query()->where('event', 'trip.invoiced')->count())->toBe(1);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.trip.invoice.show', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('a folio on an issued trip invoice cannot reopen until the trip invoice is reopened, which keeps its number', function () {
    [$setup, $sepilokStay, , $sepilokFolio, $kinabatanganFolio] = tiSetup();
    app(CloseFolio::class)($setup['manager'], $sepilokFolio);
    app(CloseFolio::class)($setup['manager'], $kinabatanganFolio);
    tiIssue($setup, $sepilokStay);
    $number = Trip::query()->sole()->invoice_number;

    expect(app(ReopenFolio::class)($setup['manager'], $kinabatanganFolio)->refusal)->toBe(FolioStatusResult::REFUSAL_TRIP_INVOICE_ISSUED);

    app(ReopenTripInvoice::class)($setup['manager'], $setup['sepilok'], $sepilokStay);

    expect(app(ReopenFolio::class)($setup['manager'], $kinabatanganFolio)->isRefused())->toBeFalse()
        ->and($kinabatanganFolio->fresh()->status)->toBe(FolioStatus::Open);

    app(CloseFolio::class)($setup['manager'], $kinabatanganFolio);
    tiIssue($setup, $sepilokStay);

    expect(Trip::query()->sole()->invoice_number)->toBe($number);
});

test('a stay cannot be added once the trip invoice is issued', function () {
    [$setup, $sepilokStay, , $sepilokFolio, $kinabatanganFolio] = tiSetup();
    app(CloseFolio::class)($setup['manager'], $sepilokFolio);
    app(CloseFolio::class)($setup['manager'], $kinabatanganFolio);
    tiIssue($setup, $sepilokStay);

    $result = app(AddTripStay::class)($setup['manager'], $setup['sepilok'], $sepilokStay, new AddTripStayData(
        propertyId: $setup['sepilok']->id,
        ratePlanId: $setup['roomRate']->id,
        roomTypeId: $setup['roomTypes']['sepilok']->id,
        arrivalDate: CarbonImmutable::parse('2026-10-25'),
        departureDate: CarbonImmutable::parse('2026-10-26'),
    ));

    expect($result->refusal)->toBe(PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED);
});
