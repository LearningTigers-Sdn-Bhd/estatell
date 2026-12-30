<?php

use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostRounding;
use App\Actions\Reservations\SeedConfirmationLetter;
use App\Enums\DefaultRoleEnum;
use App\Enums\PackageStayRole;
use App\Enums\PropertyType;
use App\Enums\StayType;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Models\BusinessDate;
use App\Models\Company;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\PackageStay;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Folio\DateRange;
use App\Services\Packages\TripSummary;
use App\Services\Property\PrintedPdf;
use App\Services\Property\PrintProfile;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\ConfirmationLetterBuilder;
use App\Services\Reservations\ConfirmationLetterResolver;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;

require_once __DIR__.'/../Support/TripSetup.php';

/**
 * @return array{0: array<string, mixed>, 1: Reservation, 2: Reservation}
 */
function bookedTrip(): array
{
    $setup = tripSetup();

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $setup[$lodge]->id]);
        app(SeedConfirmationLetter::class)($setup[$lodge], PropertyType::Resort);
    }

    $result = bookTrip($setup, tripData($setup));

    return [$setup, $result->lead->fresh(), $result->stays[0]->fresh()];
}

/**
 * @return array<string, list<string>>
 */
function letterRows(Property $property, Reservation $reservation): array
{
    $letter = app(ConfirmationLetterResolver::class)->resolve($property->fresh(), $reservation);
    $document = app(ConfirmationLetterBuilder::class)->for($property->fresh(), $reservation, $letter);

    return collect($document->bookingRows)->mapWithKeys(fn (array $row): array => [$row['label'] => $row['lines']])->all();
}

test('the letter from either lodge lists every stay of the trip and prints the trip total', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = bookedTrip();
    $tripTotal = (string) BigDecimal::of(app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay)->total())
        ->plus(app(BookingSummary::class)->for($setup['kinabatangan'], $kinabatanganStay)->total())->toScale(2);

    foreach ([[$setup['sepilok'], $sepilokStay], [$setup['kinabatangan'], $kinabatanganStay]] as [$property, $reservation]) {
        $rows = letterRows($property, $reservation);

        expect($rows['Your trip'])->toHaveCount(2)
            ->and($rows['Your trip'][0])->toContain('Tanini Sepilok', $sepilokStay->reference, '1 night')
            ->and($rows['Your trip'][1])->toContain('Tanini Kinabatangan', $kinabatanganStay->reference, '2 nights', 'MYR 1,400.00')
            ->and($rows['Trip total'])->toBe(['MYR '.number_format((float) $tripTotal, 2)]);
    }
});

test('a trip with a company prints no prices at any lodge', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = bookedTrip();
    $sepilokStay->forceFill(['company_id' => Company::factory()->for($setup['sepilok'])->create()->id])->save();

    $rows = letterRows($setup['kinabatangan'], $kinabatanganStay->fresh());

    expect($rows)->not->toHaveKey('Trip total')
        ->and($rows['Your trip'][1])->not->toContain('MYR');
});

test('the booking summary prints a part per lodge, the trip total and the trip balance', function () {
    [$setup, $sepilokStay] = bookedTrip();
    $trip = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true);

    $html = view('pdf.booking-summary', [
        'summary' => app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'trip' => $trip,
        'print' => app(PrintProfile::class)->for($setup['sepilok']->fresh()),
    ])->render();

    expect($trip->parts)->toHaveCount(2)
        ->and($trip->balanceDue)->toBe($trip->total)
        ->and($html)->toContain('Your trip', 'Tanini Sepilok', 'Tanini Kinabatangan', 'Total amount', number_format((float) $trip->total, 2));
});

test('a stay that ends on its arrival day prints one date in the trip table', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = bookedTrip();
    $unit = $kinabatanganStay->units()->sole();
    $unit->forceFill(['stay_type' => StayType::DayUse, 'departure_date' => $unit->arrival_date])->save();
    $day = $unit->arrival_date;

    $html = view('pdf.booking-summary', [
        'summary' => app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'trip' => app(TripSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'print' => app(PrintProfile::class)->for($setup['sepilok']->fresh()),
    ])->render();

    expect($html)->toContain('<td class="muted nowrap">'.$day->format('j M').'</td>')
        ->not->toContain($day->format('j').'–'.$day->format('j M'));
});

test('the printed Stay covers the whole trip, not only the dates at this lodge', function () {
    [$setup, $sepilokStay] = bookedTrip();
    $trip = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay);
    $summary = app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay);
    $arrival = collect($trip->parts)->min('arrival');
    $departure = collect($trip->parts)->max('departure');
    $stay = fn ($document): string => collect($document->strip)->firstWhere('label', 'Stay')['value'];

    expect($trip->stay)->toBe(DateRange::long($arrival, $departure).', '.(int) $arrival->diffInDays($departure).' nights')
        ->and($stay($summary))->not->toBe($trip->stay)
        ->and($stay($summary->withStay($trip->stay)))->toBe($trip->stay);

    $this->mock(PrintedPdf::class)->shouldReceive('make')->once()
        ->withArgs(fn ($property, string $view, array $data): bool => $stay($data['summary']) === $trip->stay)
        ->andReturn(Pdf::loadHTML('<p>Trip</p>'));
    $this->actingAs(User::factory()->withRole(DefaultRoleEnum::Owner)->create(['property_id' => $setup['sepilok']->id]))
        ->get(route('reservations.booking-summary', ['property' => $setup['sepilok']->code, 'reservation' => $sepilokStay->id]))
        ->assertOk();
});

test('the trip print notes a tax left out at any lodge once, under the trip total', function () {
    [$setup, $sepilokStay] = bookedTrip();

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        Tax::factory()->for($setup[$lodge])->create(['name' => 'Visitor levy', 'foreign_guests_only' => true])
            ->applicableTransactionCodes()->attach(TransactionCode::query()->where('property_id', $setup[$lodge]->id)->where('system_key', SystemTransactionCode::RoomRevenue)->sole());
    }

    Guest::query()->update(['nationality_code' => null]);

    $html = view('pdf.booking-summary', [
        'summary' => app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'trip' => app(TripSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'print' => app(PrintProfile::class)->for($setup['sepilok']->fresh()),
    ])->render();

    expect(substr_count($html, 'Visitor levy not included: guest nationality missing.'))->toBe(1);
});

test('a reservation in no trip keeps its own letter and summary', function () {
    [$setup, $sepilokStay] = bookedTrip();
    $plain = Reservation::query()->whereKey($sepilokStay->id)->first();
    $plain->packageStay()->delete();

    expect(app(TripSummary::class)->hasOtherStays($plain->fresh()))->toBeFalse()
        ->and(letterRows($setup['sepilok'], $plain->fresh()))->toHaveKey('Total')->not->toHaveKey('Your trip');
});

test('a trip prints one totals block for every lodge, by the switch of the lodge that prints it', function () {
    [$setup, $sepilokStay] = bookedTrip();
    $setup['sepilok']->bookingSummarySetting->update(['show_tax_columns' => true]);
    Tax::factory()->for($setup['kinabatangan'])->create(['rate' => '8.00', 'rate_type' => TaxRateType::Percent])
        ->applicableTransactionCodes()->attach(TransactionCode::query()->where('property_id', $setup['kinabatangan']->id)->where('system_key', SystemTransactionCode::RoomRevenue)->sole());
    $trip = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true);

    $html = view('pdf.booking-summary', [
        'summary' => app(BookingSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true),
        'trip' => $trip,
        'print' => app(PrintProfile::class)->for($setup['sepilok']->fresh()),
    ])->render();

    expect($trip->totals->total)->toBe($trip->total)
        ->and($trip->totals->balance)->toBe($trip->balanceDue)
        ->and(collect($trip->parts)->firstWhere('name', 'Tanini Kinabatangan')->lines->amountColumns->hasTax)->toBeTrue()
        ->and(substr_count($html, 'Total amount'))->toBe(1)
        ->and($html)->not->toContain('Trip total');
});

test('the trip totals add the rounding of a lodge, also one that lists no charges', function () {
    [$setup, $sepilokStay, $kinabatanganStay] = bookedTrip();
    PackageStay::query()->where('reservation_id', $sepilokStay->id)->update(['role' => PackageStayRole::Partner]);
    UnitNight::query()->whereIn('reservation_unit_id', $sepilokStay->units()->pluck('id'))->update(['base_amount' => '0.00', 'amount' => '0.00']);
    $before = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay, forPrint: true);

    foreach (['sepilok' => $sepilokStay, 'kinabatangan' => $kinabatanganStay] as $lodge => $stay) {
        TransactionCode::query()->where('property_id', $setup[$lodge]->id)->where('system_key', SystemTransactionCode::Rounding)->firstOr(fn () => TransactionCode::factory()->system(SystemTransactionCode::Rounding)->create(['property_id' => $setup[$lodge]->id]));
        BusinessDate::query()->where('property_id', $setup[$lodge]->id)->firstOr(fn () => BusinessDate::factory()->create(['property_id' => $setup[$lodge]->id]));
        $folio = Folio::query()->where('reservation_id', $stay->id)->first() ?? app(CreateFolio::class)($stay, $stay->units()->first());
        expect(app(PostRounding::class)($setup['manager'], $folio, '-0.01')->refusal)->toBeNull();
    }

    $trip = app(TripSummary::class)->for($setup['sepilok'], $sepilokStay->fresh(), forPrint: true);

    expect(array_map(fn ($part): bool => $part->hasCharges(), $before->parts))->toContain(true, false)
        ->and($trip->totals->rounding)->toBe('-0.02')
        ->and($trip->totals->gross)->toBe($before->totals->gross)
        ->and($trip->totals->total)->toBe($trip->total)
        ->and($trip->total)->toBe((string) BigDecimal::of($before->total)->minus('0.02'))
        ->and($trip->totals->payment)->toBe('0.00')
        ->and(array_map(fn ($part): bool => $part->hasCharges(), $trip->parts))->toBe(array_map(fn ($part): bool => $part->hasCharges(), $before->parts));
});
