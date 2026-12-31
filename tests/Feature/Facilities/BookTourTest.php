<?php

use App\Actions\Facilities\BookTour;
use App\Actions\Facilities\CancelFacilityBooking;
use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Packages\UpdatePriceParts;
use App\Enums\CompanyAccess;
use App\Enums\FolioType;
use App\Enums\TransactionKind;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\PackagePricePartAmount;
use App\Models\RatePlanPart;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Services\Folio\ScheduledFolioRows;
use Brick\Math\BigDecimal;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/TourSetup.php';

test('a tour on a non-room reservation is priced from its sheet and takes a place for every guest', function () {
    $setup = tourSetup();

    $result = app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup));

    $booking = FacilityBooking::query()->sole();

    expect($result->isRefused())->toBeFalse()
        ->and($booking->facility_id)->toBe($setup['boat']->id)
        ->and($booking->tour_rate_plan_id)->toBe($setup['plan']->id)
        ->and($booking->quantity)->toBe(4)
        ->and($booking->tour_adults)->toBe(2)
        ->and($booking->childAges()->pluck('age')->all())->toBe([2, 8])
        ->and($booking->unit_amount)->toBe('963.00');
});

test('posting a tour charges its price once, with the tour and its party on the line', function () {
    $setup = tourSetup();
    app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup));
    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-10-20']);

    $posted = app(PostFacilityBooking::class)($setup['owner'], FacilityBooking::query()->sole());

    $line = FolioLine::query()->whereNull('parent_line_id')->sole();

    expect($posted->isRefused())->toBeFalse()
        ->and($line->amount)->toBe('963.00')
        ->and($line->quantity)->toBe(1)
        ->and($line->description)->toBe('TK07 Kinabatangan River Day Trip · 16:00–19:00 · 2 adults, 2 children');
});

test('a full boat refuses the tour', function () {
    $setup = tourSetup();
    $setup['boat']->update(['capacity' => 5]);
    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup))->isRefused())->toBeFalse();

    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup, ['adults' => 2, 'childAges' => []]))->refusal)->toBe(FacilityBookingResult::REFUSAL_FULL);
});

test('a tour is refused with no facility, no price, an agent package for another payer, or a changed price with no reason', function (string $case, string $refusal) {
    $setup = tourSetup();
    $input = tourInput($setup);

    match ($case) {
        'no facility' => $setup['plan']->forceFill(['tour_facility_id' => null])->save(),
        'no price' => $input = tourInput($setup, ['adults' => 9, 'childAges' => []]),
        'agent package' => $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save(),
        'no reason' => $input = tourInput($setup, ['overrideTotal' => '900.00']),
        'not a day package' => $setup['plan']->forceFill(['fixed_nights' => 1, 'tour_facility_id' => null])->save(),
    };

    expect(app(BookTour::class)->forEvent($setup['owner'], $setup['event'], $input)->refusal)->toBe($refusal)
        ->and(FacilityBooking::query()->exists())->toBeFalse();
})->with([
    ['no facility', FacilityBookingResult::REFUSAL_TOUR_FACILITY_MISSING],
    ['no price', FacilityBookingResult::REFUSAL_TOUR_PRICE_MISSING],
    ['agent package', FacilityBookingResult::REFUSAL_TOUR_NOT_FOR_COMPANY],
    ['no reason', FacilityBookingResult::REFUSAL_TOUR_REASON_REQUIRED],
    ['not a day package', FacilityBookingResult::REFUSAL_TOUR_NOT_FOUND],
]);

test('an agent package books for the agent, and a changed price is logged with its reason', function () {
    $setup = tourSetup();
    $agent = Company::factory()->for($setup['property'])->create();
    $setup['plan']->forceFill(['company_access' => CompanyAccess::Selected])->save();
    $setup['plan']->companies()->attach($agent, ['at_desk' => true, 'in_portal' => false]);
    $setup['event']->forceFill(['payer_guest_id' => null, 'payer_company_id' => $agent->id])->save();

    $result = app(BookTour::class)->forEvent($setup['owner'], $setup['event']->refresh(), tourInput($setup, ['overrideTotal' => '900.00', 'overrideReason' => 'Agent group rate']));

    expect($result->isRefused())->toBeFalse()
        ->and(FacilityBooking::query()->sole()->unit_amount)->toBe('900.00')
        ->and(Activity::query()->where('event', 'facility_bookings.tour_price_changed')->sole()->properties['reason'])->toBe('Agent group rate');
});

test('the Book tour Sheet quotes the tour and books it on the event', function () {
    $setup = tourSetup();
    $code = $setup['property']->code;

    $this->actingAs($setup['owner'])
        ->postJson(route('tours.quote', $code), ['rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'adults' => 1, 'child_ages' => [6]])
        ->assertOk()
        ->assertJson(['total' => '716.00', 'payingPax' => 2, 'rooms' => [['parts' => [['label' => 'Adult', 'amount' => '398.00'], ['label' => 'Child', 'amount' => '318.00']]]]]);

    $this->actingAs($setup['owner'])
        ->post(route('tours.store', $code), ['event_id' => $setup['event']->id, 'rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 2, 'child_ages' => []])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.message', 'TK07 Kinabatangan River Day Trip booked.');

    $this->actingAs($setup['owner'])
        ->post(route('tours.store', $code), ['event_id' => $setup['event']->id, 'rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 9])
        ->assertSessionHasErrors(['adults' => 'TK07 Kinabatangan River Day Trip has no price for this date or party.']);
});

test('a tour outside the dates of its event is refused on the date', function () {
    $setup = tourSetup();

    $this->actingAs($setup['owner'])
        ->post(route('tours.store', $setup['property']->code), ['event_id' => $setup['event']->id, 'rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-25', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 2])
        ->assertSessionHasErrors('booking_date');

    expect($setup['event']->facilityBookings()->count())->toBe(0);
});

test('the quote names the field it refuses', function (array $input, string $field, string $message) {
    $setup = tourSetup();

    $this->actingAs($setup['owner'])
        ->postJson(route('tours.quote', $setup['property']->code), ['rate_plan_id' => $setup['plan']->id, 'tour_date' => '2026-10-20', 'adults' => 2, 'child_ages' => [], ...$input])
        ->assertJsonValidationErrors([$field => $message]);
})->with([
    'child too old' => [['child_ages' => [8, 18]], 'child_ages.1', 'Enter an age from 0 to 17.'],
    'no adult' => [['adults' => 0], 'adults', 'Enter 1 to 99 adults.'],
]);

test('a staying guest books a tour on their reservation, charged to the folio picked, and the Activities tab offers it', function () {
    $setup = tourSetup();
    $reservation = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    ReservationUnit::factory()->for($reservation)->create(['arrival_date' => '2026-10-19', 'departure_date' => '2026-10-21']);
    $master = Folio::factory()->create(['property_id' => $setup['property']->id, 'reservation_id' => $reservation->id, 'type' => FolioType::Master]);

    $result = app(BookTour::class)->forReservation($setup['owner'], $reservation, tourInput($setup, ['chargeTo' => 'f'.$master->id, 'childAges' => []]));

    expect($result->isRefused())->toBeFalse()
        ->and(FacilityBooking::query()->sole()->only(['reservation_id', 'folio_id', 'unit_amount', 'quantity']))->toBe(['reservation_id' => $reservation->id, 'folio_id' => $master->id, 'unit_amount' => '796.00', 'quantity' => 2]);

    $this->actingAs($setup['owner'])
        ->get(route('reservations.facilities', [$setup['property']->code, $reservation]))
        ->assertInertia(fn ($page) => $page->where('tours.0.id', $setup['plan']->id)
            ->where('tours.0.facilityName', 'River boat')
            ->where('facilityBookings.0.tourName', 'TK07 Kinabatangan River Day Trip')
            ->where('facilityBookings.0.amount', '796.00')
            ->where('facilityBookings.0.canEdit', false));
});

/**
 * The tour of `tourSetup()` with 8% SST on the boat's item and 100.00 of each adult's price (50.00 of a child's) on
 * an item with no tax.
 *
 * @return array<string, mixed>
 */
function tourWithParts(): array
{
    $setup = tourSetup();
    Tax::factory()->for($setup['property'])->create(['rate' => '8.00', 'is_inclusive' => false])->applicableTransactionCodes()->attach($setup['boat']->chargeItem->transaction_code_id);
    $part = RatePlanPart::factory()->for($setup['plan'])->create(['charge_item_id' => ChargeItem::factory()->for($setup['property'])->create()->id, 'name' => 'Park fees']);

    foreach ($setup['plan']->packagePrices()->with('childAmounts')->get() as $row) {
        $row->partAmounts()->create(['rate_plan_part_id' => $part->id, 'amount' => '100.00']);
        $row->partAmounts()->create(['rate_plan_part_id' => $part->id, 'property_age_group_id' => $row->childAmounts->sole()->property_age_group_id, 'amount' => '50.00']);
    }

    return $setup;
}

/** @return array<string, string> The folio's lines net of reversals, by description. */
function tourLines(): array
{
    return FolioLine::query()->orderBy('id')->get()->groupBy(fn (FolioLine $line): string => $line->transactionCode->kind === TransactionKind::Tax ? 'tax' : explode(' · ', $line->description)[0])
        ->map(fn ($lines): string => (string) BigDecimal::sum('0.00', ...$lines->pluck('amount')))->all();
}

test('a tour with price parts is taxed only on the hotel part, once, and Scheduled shows the same', function () {
    $setup = tourWithParts();
    app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup));
    $booking = FacilityBooking::query()->sole();
    $scheduled = collect(app(ScheduledFolioRows::class)->forFacilityBookings($setup['property'], [$booking->folio_id]))->flatMap(fn (array $block): array => array_column($block['rows'], 'amount'))->all();
    BusinessDate::query()->where('property_id', $setup['property']->id)->update(['date' => '2026-10-20']);

    app(PostFacilityBooking::class)($setup['owner'], $booking);
    app(PostFacilityBooking::class)($setup['owner'], $booking);

    // 963.00: 2 adults 200.00 and a child 50.00 of park fees; the boat 713.00 at 8%.
    expect(tourLines())->toBe(['TK07 Kinabatangan River Day Trip' => '713.00', 'tax' => '57.04', 'Park fees' => '250.00'])
        ->and($scheduled)->toBe(['713.00', '57.04', '250.00']);
});

test('a changed tour price keeps the proportion, and cancelling reverses every part', function () {
    $setup = tourWithParts();
    app(BookTour::class)->forEvent($setup['owner'], $setup['event'], tourInput($setup, ['childAges' => [], 'overrideTotal' => '398.00', 'overrideReason' => 'Half price']));
    $booking = FacilityBooking::query()->sole();
    app(PostFacilityBooking::class)($setup['owner'], $booking);

    expect(tourLines())->toBe(['TK07 Kinabatangan River Day Trip' => '298.00', 'tax' => '23.84', 'Park fees' => '100.00']);

    expect(app(CancelFacilityBooking::class)($setup['owner'], $booking)->isRefused())->toBeFalse()
        ->and((string) BigDecimal::sum('0.00', ...FolioLine::query()->pluck('amount')))->toBe('0.00');
});

test('a charged tour takes its new price parts once, and cancelling it then reverses the correction', function () {
    $setup = tourWithParts();
    $parts = PackagePricePartAmount::query()->get();
    PackagePricePartAmount::query()->delete();
    $reservation = Reservation::factory()->create(['property_id' => $setup['property']->id, 'booker_guest_id' => Guest::factory()->create(['property_id' => $setup['property']->id, 'nationality_code' => 'MY'])->id]);
    ReservationUnit::factory()->for($reservation)->create(['arrival_date' => '2026-10-19', 'departure_date' => '2026-10-21']);
    $master = Folio::factory()->create(['property_id' => $setup['property']->id, 'reservation_id' => $reservation->id, 'type' => FolioType::Master]);
    expect(app(BookTour::class)->forReservation($setup['owner'], $reservation, tourInput($setup, ['chargeTo' => 'f'.$master->id]))->refusal)->toBeNull();
    $booking = FacilityBooking::query()->sole();
    app(PostFacilityBooking::class)($setup['owner'], $booking);
    $parts->each(fn (PackagePricePartAmount $part) => PackagePricePartAmount::query()->forceCreate($part->only(['package_price_id', 'rate_plan_part_id', 'property_age_group_id', 'amount'])));

    // The whole 963.00 was taxed: 77.04. Only the boat, 713.00, is: 57.04.
    expect(app(UpdatePriceParts::class)($setup['owner'], $setup['property'], $reservation, 'Park fees', '-20.00')->refusal)->toBeNull()
        ->and((string) BigDecimal::sum('0.00', ...FolioLine::query()->pluck('amount')))->toBe('1020.04')
        ->and(FolioLine::query()->where('idempotency_key', 'like', 'facility:'.$booking->id.':fix:1%')->pluck('amount')->all())->toBe(['713.00', '57.04', '250.00'])
        ->and(app(PostFacilityBooking::class)($setup['owner'], $booking)->replayed)->toBeTrue();

    expect(app(CancelFacilityBooking::class)($setup['owner'], $booking)->isRefused())->toBeFalse()
        ->and((string) BigDecimal::sum('0.00', ...FolioLine::query()->pluck('amount')))->toBe('0.00');
});
