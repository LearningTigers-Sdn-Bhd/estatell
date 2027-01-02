<?php

use App\Actions\Facilities\FacilityBookingResult;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Folio\CloseFolio;
use App\Actions\Folio\FolioStatusResult;
use App\Actions\Folio\ReopenFolio;
use App\Actions\Packages\AddDayTrip;
use App\Actions\Packages\CancelDayTrip;
use App\Actions\Packages\DayTripResult;
use App\Actions\Packages\IssueTripInvoice;
use App\Actions\Packages\PackageBookingResult;
use App\Actions\Packages\PayTrip;
use App\Actions\Packages\PayTripResult;
use App\Actions\Packages\SettleTripResult;
use App\Actions\Packages\SettleTripToCityLedger;
use App\Actions\Packages\TripInvoiceResult;
use App\Data\Packages\PayTripData;
use App\Data\Packages\TripMoneyData;
use App\Data\Reports\ReportFilters;
use App\Enums\EventStatus;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\SurchargeType;
use App\Enums\SystemTransactionCode;
use App\Enums\UnitStatus;
use App\Features\Facilities;
use App\Models\ArInvoice;
use App\Models\BusinessDate;
use App\Models\ChargeItem;
use App\Models\Company;
use App\Models\Event;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Guest;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\TransactionCode;
use App\Models\Trip;
use App\Models\UnitNight;
use App\Services\Events\EventBookingSummary;
use App\Services\Packages\ReservationPackageTags;
use App\Services\Packages\TripInvoice;
use App\Services\Packages\TripInvoiceShares;
use App\Services\Packages\TripInvoicing;
use App\Services\Packages\TripSummary;
use App\Services\Payments\PaymentReceipt;
use App\Services\Payments\ReceiptShare;
use App\Services\Reports\InvoicePeriod;
use App\Services\Reports\TripInvoiceSource;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/DayTripSetup.php';

/** Charge every tour, as the night audit of its day does. */
function chargeTours(array $setup): void
{
    BusinessDate::query()->update(['date' => '2026-10-21']);
    FacilityBooking::query()->get()->each(fn (FacilityBooking $booking) => expect(app(PostFacilityBooking::class)($setup['manager'], $booking)->isRefused())->toBeFalse());
}

/**
 * A checked-out booking at Sepilok with 200.00 on its Master folio, paid by an agent when asked, and its day trip, charged unless asked.
 *
 * @return array{0: array<string, mixed>, 1: Folio, 2: Folio} The setup, the lead's folio and the day trip's.
 */
function chargedDayTrip(bool $agent = false, bool $charged = true): array
{
    $setup = dayTripSetup();
    addDayTrip($setup);
    ReservationUnit::query()->update(['status' => UnitStatus::CheckedOut, 'checked_in_at' => now(), 'checked_out_at' => now()]);
    // The 200.00 of the night is the line on the Master folio below, so the night itself has nothing left to charge.
    UnitNight::query()->update(['amount' => '0.00', 'base_amount' => '0.00']);
    Folio::query()->where('reservation_id', $setup['reservation']->id)->delete();
    $lead = Folio::factory()->master()->create([
        'property_id' => $setup['sepilok']->id,
        'reservation_id' => $setup['reservation']->id,
        'payer_company_id' => $agent ? Company::factory()->create(['property_id' => $setup['sepilok']->id])->id : null,
    ]);
    FolioLine::factory()->create(['folio_id' => $lead->id, 'unit_amount' => '200.00', 'amount' => '200.00']);

    if ($charged) {
        chargeTours($setup);
    }

    return [$setup, $lead, Folio::query()->where('type', FolioType::Event)->sole()];
}

test('a guest who stays only at one lodge takes a day trip at another, on its own folio and in one trip', function () {
    $setup = dayTripSetup();

    $result = addDayTrip($setup);

    $event = Event::query()->sole();
    $trip = Trip::query()->sole();
    expect($result->isRefused())->toBeFalse()
        ->and($event->property_id)->toBe($setup['kinabatangan']->id)
        ->and($event->name)->toBe('River Day Trip')
        ->and($event->status)->toBe(EventStatus::Confirmed)
        ->and($event->starts_on->toDateString())->toBe('2026-10-21')
        ->and($event->trip_id)->toBe($trip->id)
        ->and($event->notes)->toContain($setup['reservation']->reference)
        ->and($event->payerGuest->full_name)->toBe('Anna Weber')
        ->and($event->payerGuest->property_id)->toBe($setup['kinabatangan']->id)
        ->and($trip->lead_reservation_id)->toBe($setup['reservation']->id)
        ->and(FacilityBooking::query()->sole()->only(['event_id', 'quantity', 'unit_amount']))->toBe(['event_id' => $event->id, 'quantity' => 2, 'unit_amount' => '600.00'])
        ->and(Activity::query()->where('event', 'trip.day_trip_added')->sole()->subject_id)->toBe($setup['reservation']->id);
});

test('a day trip joins the trip a booking is already in, whichever of its stays adds it', function () {
    $setup = dayTripSetup();
    $trip = bookTrip($setup, tripData($setup));

    addDayTrip($setup, $trip->stays[0]);

    expect(Trip::query()->count())->toBe(1)
        ->and(Event::query()->sole()->trip_id)->toBe($trip->lead->packageStay->package_group_id)
        ->and(PackageStay::query()->count())->toBe(2);
});

test('at the trip lodge the company of the trip pays for the day trip', function () {
    $setup = dayTripSetup();
    $company = Company::factory()->create(['property_id' => $setup['sepilok']->id]);
    $setup['reservation']->forceFill(['company_id' => $company->id])->save();
    Feature::for($setup['sepilok'])->activate(Facilities::class);
    $setup['tour']->forceFill(['property_id' => $setup['sepilok']->id])->save();
    $setup['boat']->forceFill(['property_id' => $setup['sepilok']->id])->save();

    $result = app(AddDayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation'], dayTripInput($setup, lodge: 'sepilok'));

    expect($result->event->payer_company_id)->toBe($company->id)
        ->and($result->event->payer_guest_id)->toBeNull();
});

test('a day trip is refused, writing nothing, when it cannot join the trip', function (Closure $change, string $refusal) {
    $setup = dayTripSetup();
    $guests = Guest::query()->count();
    $result = $change($setup);

    expect($result)->toBeInstanceOf(DayTripResult::class)
        ->and($result->refusal)->toBe($refusal)
        ->and(Event::query()->count())->toBe(0)
        ->and(Trip::query()->count())->toBe(0)
        ->and(Guest::query()->count())->toBe($guests)
        ->and(Activity::query()->where('event', 'trip.day_trip_added')->exists())->toBeFalse();
})->with([
    'a full boat' => [function (array $setup) {
        $setup['boat']->update(['capacity' => 1]);

        return addDayTrip($setup);
    }, FacilityBookingResult::REFUSAL_FULL],
    'no price that day' => [fn (array $setup) => addDayTrip($setup, overrides: ['tourDate' => '2027-05-01']), FacilityBookingResult::REFUSAL_TOUR_PRICE_MISSING],
    'a plan that is not a tour' => [fn (array $setup) => addDayTrip($setup, overrides: ['ratePlanId' => $setup['tk02']->id]), FacilityBookingResult::REFUSAL_TOUR_NOT_FOUND],
    'a lodge with no access' => [fn (array $setup) => addDayTrip($setup, actor: 'sepilokOwner'), DayTripResult::REFUSAL_ACCESS_DENIED],
    'a lodge with facilities off' => [function (array $setup) {
        Feature::for($setup['kinabatangan'])->deactivate(Facilities::class);

        return addDayTrip($setup);
    }, DayTripResult::REFUSAL_ACCESS_DENIED],
    'another company' => [function (array $setup) {
        $setup['kinabatangan']->forceFill(['legal_name' => 'Another Sdn. Bhd.'])->save();

        return addDayTrip($setup);
    }, PackageBookingResult::REFUSAL_TRIP_SUPPLIERS_DIFFER],
    'a cancelled booking' => [function (array $setup) {
        ReservationUnit::query()->update(['status' => UnitStatus::Cancelled]);

        return addDayTrip($setup);
    }, PackageBookingResult::REFUSAL_RESERVATION_NOT_LIVE],
]);

test('the New trip page books a day trip with the trip, and a refused one books nothing', function () {
    $setup = dayTripSetup();
    $before = Reservation::query()->count();
    $payload = fn (int $adults): array => [
        'booking_source_id' => $setup['reservation']->booking_source_id,
        'booker' => ['full_name' => 'Tom Baker', 'nationality_code' => 'GB'],
        'rooms' => [['adults' => 2, 'child_ages' => []]],
        'legs' => [['property_id' => $setup['sepilok']->id, 'arrival_date' => '2026-10-22', 'departure_date' => '2026-10-23', 'room_type_id' => $setup['roomTypes']['sepilok']->id, 'rate_plan_id' => $setup['roomRate']->id]],
        'day_trips' => [['property_id' => $setup['kinabatangan']->id, 'rate_plan_id' => $setup['tour']->id, 'tour_date' => '2026-10-22', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => $adults, 'child_ages' => []]],
    ];

    $this->actingAs($setup['manager'])
        ->get(route('reservations.package.create', $setup['sepilok']->code))
        ->assertInertia(fn ($page) => $page->where('dayTripLodges.0.name', 'Tanini Kinabatangan')->where('dayTripLodges.0.tours.0.name', 'River Day Trip'));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['sepilok']->code), $payload(11))
        ->assertSessionHasErrors(['day_trips.0' => 'River boat is fully booked at that time.']);
    expect(Reservation::query()->count())->toBe($before);

    $this->actingAs($setup['manager'])
        ->post(route('reservations.package.store', $setup['sepilok']->code), $payload(2))
        ->assertSessionHasNoErrors();
    expect(Reservation::query()->count())->toBe($before + 1)
        ->and(Event::query()->sole()->payerGuest->full_name)->toBe('Tom Baker');
});

test('the Trip card offers, adds, lists and cancels a day trip', function () {
    $setup = dayTripSetup();
    $route = ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id];
    $page = fn () => $this->actingAs($setup['manager'])->get(route('reservations.show', $route));

    $page()->assertInertia(fn ($inertia) => $inertia->where('canAddDayTrip', true)->where('package', null)
        ->reloadOnly('addDayTripOptions', fn ($reload) => $reload->where('addDayTripOptions.adults', 2)->where('addDayTripOptions.defaultDate', '2026-10-21')->has('addDayTripOptions.lodges', 1)));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.day-trips.store', $route), ['property_id' => $setup['kinabatangan']->id, 'rate_plan_id' => $setup['tour']->id, 'tour_date' => '2026-10-21', 'starts_at' => '16:00', 'ends_at' => '19:00', 'adults' => 2])
        ->assertSessionHasNoErrors();
    $event = Event::query()->sole();

    // 200.00 at Sepilok, and 600.00 with 48.00 SST at Kinabatangan.
    $page()->assertInertia(fn ($inertia) => $inertia->has('package.stays', 2)
        ->where('package.stays', fn (Collection $stays): bool => $stays->pluck('tourName')->all() === [null, 'River Day Trip'] && $stays->every(fn (array $stay): bool => ! $stay['overlaps']))
        ->where('tripMoney.total', '848.00')
        ->where('tripMoney.amountToPay', '848.00'));
    expect(app(ReservationPackageTags::class)->forReservations(collect([$setup['reservation']]))[$setup['reservation']->id]->detail)->toBe('Also at Tanini Kinabatangan (day trip)');

    $this->actingAs($setup['manager'])
        ->get(route('events.show', ['property' => $setup['kinabatangan']->code, 'event' => $event->id]))
        ->assertInertia(fn ($inertia) => $inertia->where('event.tripReference', $setup['reservation']->reference));

    $this->actingAs($setup['manager'])
        ->post(route('reservations.trip.day-trips.cancel', [...$route, 'event' => $event->id]))
        ->assertInertiaFlash('toast.message', 'Day trip cancelled.');
    expect($event->fresh()->status)->toBe(EventStatus::Cancelled)
        ->and(FacilityBooking::query()->live()->count())->toBe(0);
    $page()->assertInertia(fn ($inertia) => $inertia->where('tripMoney', null));
});

test('a day trip of another trip, or at a lodge without access, cannot be cancelled', function () {
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;
    $other = plainSepilokBooking([...$setup]);
    $cancel = fn (string $actor, Reservation $from): ?string => app(CancelDayTrip::class)($setup[$actor], $setup['sepilok'], $from, $event->id);

    expect($cancel('manager', $other))->toBe(CancelDayTrip::REFUSAL_NOT_LINKED)
        ->and($cancel('sepilokOwner', $setup['reservation']))->toBe(CancelDayTrip::REFUSAL_ACCESS_DENIED)
        ->and($event->fresh()->status)->toBe(EventStatus::Confirmed);
});

test('the trip documents print the day trip with its tour, party and price', function () {
    $setup = dayTripSetup();
    addDayTrip($setup);

    $trip = app(TripSummary::class)->for($setup['sepilok'], $setup['reservation']->fresh(), forPrint: true);
    $part = collect($trip->parts)->firstWhere('tourName', 'River Day Trip');

    expect($trip->total)->toBe('848.00')
        ->and($trip->totals->total)->toBe('848.00')
        ->and($part->total)->toBe('648.00')
        ->and($part->rooms[0]->quantity)->toBe('2 adults')
        ->and($part->rooms[0]->note)->toBe('River boat · 16:00–19:00')
        ->and($part->hasCharges())->toBeTrue();

    $this->actingAs($setup['manager'])
        ->get(route('reservations.booking-summary', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('paying the trip pays the day trip at its own lodge, once', function () {
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;
    $key = (string) Str::uuid();
    $pay = fn () => app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: '848.00', reference: null, idempotencyKey: $key));

    expect($pay()->isRefused())->toBeFalse()
        ->and($pay()->isRefused())->toBeFalse()
        ->and(Payment::query()->count())->toBe(2)
        ->and((string) Payment::query()->where('property_id', $setup['kinabatangan']->id)->sole()->amount)->toBe('648.00')
        ->and(app(EventBookingSummary::class)->for($setup['kinabatangan']->fresh(), $event->fresh())->balanceDue)->toBe('0.00')
        ->and(app(BookingSummary::class)->for($setup['sepilok']->fresh(), $setup['reservation']->fresh())->balanceDue)->toBe('0.00');
});

test('the one trip invoice covers the day trip, and its folio follows the invoice', function () {
    [$setup, $lead, $folio] = chargedDayTrip();
    $issue = fn () => app(IssueTripInvoice::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh());

    expect($issue()->folios)->toBe(['Tanini Sepilok · '.$lead->number, 'Tanini Kinabatangan · '.$folio->number]);

    foreach ([[$lead, '-200.00'], [$folio, '-648.00']] as [$each, $payment]) {
        FolioLine::factory()->create(['folio_id' => $each->id, 'unit_amount' => $payment, 'amount' => $payment]);
        expect(app(CloseFolio::class)($setup['manager'], $each)->isRefused())->toBeFalse();
    }

    $trip = $issue()->trip;
    $document = app(TripInvoice::class)->for($trip->fresh());
    $row = app(TripInvoiceSource::class)->rows($setup['sepilok'], InvoicePeriod::for($setup['sepilok'], new ReportFilters(from: now()->toDateString(), to: now()->toDateString())));

    expect($folio->fresh()->invoice_number)->toBeNull()
        ->and($document->parts)->toHaveCount(2)
        ->and($document->parts[1]->heading)->toBe('Tanini Kinabatangan · '.Event::query()->sole()->number.' · 21 Oct 2026')
        ->and(explode(', ', $row[0]->folio))->toEqualCanonicalizing([$lead->number, $folio->number])
        ->and(app(ReopenFolio::class)($setup['manager'], $folio->fresh())->refusal)->toBe(FolioStatusResult::REFUSAL_TRIP_INVOICE_ISSUED)
        ->and(addDayTrip($setup, $setup['reservation']->fresh())->refusal)->toBe(PackageBookingResult::REFUSAL_TRIP_INVOICE_ISSUED);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.trip.invoice.show', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))
        ->assertOk();
});

test('an agent gets the day trip on the one AR invoice, and its revenue and tax stay at its lodge', function () {
    [$setup, $lead, $folio] = chargedDayTrip(agent: true);

    $result = app(SettleTripToCityLedger::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh());

    expect($result->refusal)->toBeNull()
        ->and((string) ArInvoice::query()->sole()->amount)->toBe('848.00')
        ->and(FolioLine::query()->where('folio_id', $folio->id)->orderBy('id')->pluck('amount')->all())->toBe(['600.00', '48.00', '-648.00'])
        ->and(FolioLine::query()->where('folio_id', $lead->id)->where('amount', '648.00')->sole()->description)->toBe('Tanini Kinabatangan · '.Event::query()->sole()->number.' · 21 Oct 2026')
        // Settling moves the balance between the lodges: no booking looks in credit or in debt after it.
        ->and(TripMoneyData::fromSummary(app(TripSummary::class)->for($setup['sepilok'], $setup['reservation']->fresh())))->toMatchObject(['amountToPay' => '0.00', 'credits' => []])
        ->and($folio->fresh()->status)->toBe(FolioStatus::Closed)
        ->and(Event::query()->sole()->status)->toBe(EventStatus::Completed);
});

test('an agent payment of a trip with a day trip gives each lodge what it billed', function () {
    [$setup] = chargedDayTrip(agent: true);
    app(SettleTripToCityLedger::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh());

    expect(app(TripInvoiceShares::class)->forAllocation(ArInvoice::query()->sole(), '848.00'))->toBe([
        $setup['sepilok']->id => '200.00',
        $setup['kinabatangan']->id => '648.00',
    ]);
});

test('the trip is not billed while its tour is not charged yet', function () {
    [$setup] = chargedDayTrip(agent: true, charged: false);
    $name = 'Tanini Kinabatangan · '.Event::query()->sole()->number;

    $settled = app(SettleTripToCityLedger::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh());
    Folio::query()->update(['status' => FolioStatus::Closed]);
    $issued = app(IssueTripInvoice::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh());

    expect($settled->refusal)->toBe(SettleTripResult::REFUSAL_DAY_TRIP_UNCHARGED)
        ->and($settled->folios)->toBe([$name])
        ->and($issued->refusal)->toBe(TripInvoiceResult::REFUSAL_DAY_TRIP_UNCHARGED)
        ->and(ArInvoice::query()->count())->toBe(0);
});

test('a cancelled day trip with nothing on its folio does not hold up the trip invoice', function () {
    $setup = dayTripSetup();
    addDayTrip($setup);
    $cancelled = addDayTrip($setup, $setup['reservation']->fresh())->event;
    app(CancelDayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation'], $cancelled->id);

    $folios = app(TripInvoicing::class)->folios(Trip::query()->sole());

    expect($folios->pluck('event_id')->filter()->values()->all())->toBe([Event::query()->whereKeyNot($cancelled->id)->sole()->id]);
});

test('a fee on a cancelled day trip gets its own invoice number when the trip has nothing else to share it with', function () {
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;
    app(CancelDayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation'], $event->id);

    $closed = app(CloseFolio::class)($setup['manager'], Folio::query()->where('event_id', $event->id)->sole());

    expect($closed->isRefused())->toBeFalse()
        ->and(Folio::query()->where('event_id', $event->id)->sole()->invoice_number)->not->toBeNull();
});

test('a credit on a cancelled day trip never hides what the live bookings still owe', function () {
    $setup = dayTripSetup();
    $cancelled = addDayTrip($setup)->event;
    addDayTrip($setup, $setup['reservation']->fresh());
    $pay = fn (string $amount) => app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: $amount, reference: null, idempotencyKey: (string) Str::uuid()));
    $money = fn (): array => $this->actingAs($setup['manager'])->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))->inertiaProps('tripMoney');

    // 200.00 and two tours of 648.00: half of all of it is paid, then one tour is cancelled with its 324.00.
    $pay('748.00');
    app(CancelDayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation'], $cancelled->id);
    $before = $money();
    $pay($before['amountToPay']);

    expect($before['amountToPay'])->toBe('424.00')
        ->and($before['credits'])->toHaveCount(1)
        ->and($before['credits'][0])->toMatchArray(['name' => 'Tanini Kinabatangan', 'reference' => $cancelled->number, 'amount' => '324.00', 'isRefund' => true])
        ->and(app(BookingSummary::class)->for($setup['sepilok']->fresh(), $setup['reservation']->fresh())->balanceDue)->toBe('0.00')
        ->and($money()['amountToPay'])->toBe('0.00')
        ->and($money()['credits'][0]['amount'])->toBe('324.00');
});

test('the refund still shows when the only day trip is cancelled after it was paid', function () {
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;
    app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: '848.00', reference: null, idempotencyKey: (string) Str::uuid()));
    app(CancelDayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation'], $event->id);

    $this->actingAs($setup['manager'])
        ->get(route('reservations.show', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn ($page) => $page->where('tripMoney.credits.0.amount', '648.00')->where('tripMoney.amountToPay', '0.00')->where('canInvoiceTrip', false));
});

test('sending the same trip payment again records nothing, also when the lead owes nothing', function () {
    $setup = dayTripSetup();
    addDayTrip($setup);
    $pay = fn (string $amount, string $key) => app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: $amount, reference: null, idempotencyKey: $key));
    $pay('848.00', (string) Str::uuid());
    addDayTrip($setup, $setup['reservation']->fresh());
    $key = (string) Str::uuid();

    $pay('648.00', $key);
    $pay('648.00', $key);

    expect(Payment::query()->count())->toBe(3)
        ->and((string) BigDecimal::sum(...Payment::query()->pluck('amount')->all()))->toBe('1496.00');
});

test('paying the trip pays the fee of a cancelled day trip on its own folio', function () {
    [$setup, $lead, $folio] = chargedDayTrip();
    $folio->event->forceFill(['status' => EventStatus::Cancelled])->save();

    $result = app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: '848.00', reference: null, idempotencyKey: (string) Str::uuid()));

    expect($result->isRefused())->toBeFalse()
        ->and((string) Payment::query()->where('folio_id', $folio->id)->sole()->amount)->toBe('648.00')
        ->and((string) Payment::query()->where('folio_id', $lead->id)->sole()->amount)->toBe('200.00');
});

/**
 * A trip with one payment of 424.00 over 848.00 owed: 100.00 for the stay (the lead) and 324.00 for the day trip.
 *
 * @return array{0: array<string, mixed>, 1: Event, 2: Payment, 3: Payment}
 */
function paidDayTrip(): array
{
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        TransactionCode::factory()->system(SystemTransactionCode::Refund)->create(['property_id' => $setup[$lodge]->id]);
    }

    return [$setup, $event, ...payDayTrip($setup, '424.00')->payments];
}

function payDayTrip(array $setup, string $amount): PayTripResult
{
    return app(PayTrip::class)($setup['manager'], $setup['sepilok'], $setup['reservation']->fresh(), new PayTripData(paymentMethodId: $setup['sepilokCash']->id, amount: $amount, reference: null, idempotencyKey: (string) Str::uuid()));
}

/** Post to a payment route of the day trip's event folio at Kinabatangan. */
function postDayTripShare(array $setup, Payment $share, string $route, array $data = []): TestResponse
{
    return test()->actingAs($setup['manager'])->post(route('events.folios.payments.'.$route, [
        'property' => $setup['kinabatangan']->code,
        'event' => $share->folio->event_id,
        'folio' => $share->folio_id,
        'payment' => $share->id,
    ]), ['idempotency_key' => (string) Str::uuid(), ...$data]);
}

test('a trip payment with a day trip has one receipt that names the day trip', function () {
    [$setup, $event, $stayShare, $dayTripShare] = paidDayTrip();

    $receipt = app(PaymentReceipt::class)->forPayment($dayTripShare);

    expect($dayTripShare->receipt_number)->toBe($stayShare->receipt_number)
        ->and($dayTripShare->trip_id)->toBe($event->trip_id)
        ->and($receipt->issuer->id)->toBe($setup['sepilok']->id)
        ->and($receipt->trip)->toBe('21–22 Oct 2026 · 2 properties')
        ->and($receipt->total)->toBe('424.00')
        ->and(array_map(fn (ReceiptShare $share): array => [$share->reservationReference, $share->stay, $share->amount], $receipt->shares)[1])->toBe([$event->number, '21 Oct 2026', '324.00'])
        ->and(array_column(app(TripSummary::class)->for($setup['sepilok'], $setup['reservation']->fresh())->payments, 'amount'))->toBe(['-424.00']);
});

test('the preview of a trip payment lists the day trip, and a fixed fee is charged once', function () {
    $setup = dayTripSetup();
    $event = addDayTrip($setup)->event;

    foreach (['sepilok', 'kinabatangan'] as $lodge) {
        $setup[$lodge.'Cash']->forceFill(['surcharge_type' => SurchargeType::Fixed, 'surcharge_value' => '5.00', 'surcharge_charge_item_id' => ChargeItem::factory()->create(['property_id' => $setup[$lodge]->id])->id])->save();
    }

    $quote = $this->actingAs($setup['manager'])->postJson(route('reservations.trip.payments.quote', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]), ['payment_method_id' => $setup['sepilokCash']->id, 'amount' => '848.00'])->assertOk()->json();
    payDayTrip($setup, '848.00');

    expect($quote['shares'][1])->toBe(['propertyName' => 'Tanini Kinabatangan', 'reference' => $event->number, 'owes' => '648.00', 'amount' => '648.00'])
        ->and([$quote['total'], $quote['error']])->toBe(['853.00', null])
        ->and((string) Payment::query()->sum('amount'))->toBe('853.00');
});

test('the folio of a stay offers the whole trip when a day trip is the only other booking', function () {
    $setup = dayTripSetup();
    $start = fn (): ?string => $this->actingAs($setup['manager'])->get(route('reservations.folio', ['property' => $setup['sepilok']->code, 'reservation' => $setup['reservation']->id]))->inertiaProps('folio.tripPaymentStart');

    expect($start())->toBeNull();
    addDayTrip($setup);
    expect($start())->not->toBeNull();
});

test('the event page shows the whole trip payment and refunds all of it or the day trip only', function () {
    [$setup, $event, , $share] = paidDayTrip();
    $row = collect($this->actingAs($setup['manager'])->get(route('events.show', ['property' => $setup['kinabatangan']->code, 'event' => $event->id]))->assertOk()->inertiaProps('folio.rows'))->firstWhere('paymentId', $share->id);

    postDayTripShare($setup, $share, 'refunds.store', ['amount' => '24.00', 'scope' => 'this_stay'])->assertSessionHasNoErrors();
    $quote = postDayTripShare($setup, $share, 'refunds.quote', ['amount' => '40.00'])->assertOk()->json();
    postDayTripShare($setup, $share, 'refunds.store', ['amount' => '40.00', 'scope' => 'whole_trip'])->assertSessionHasNoErrors();

    expect($row['tripPayment']['amount'])->toBe('424.00')
        ->and(array_column($row['tripPayment']['shares'], 'reference'))->toContain($event->number)
        ->and(array_column($quote['shares'], 'amount'))->toBe(['10.00', '30.00'])
        ->and(Payment::query()->whereNotNull('refund_of_id')->orderBy('id')->pluck('amount')->all())->toBe(['24.00', '10.00', '30.00']);
});

test('a void from the event page takes back the whole trip payment, as it has one receipt', function () {
    [$setup, , $stayShare, $share] = paidDayTrip();

    postDayTripShare($setup, $share, 'void', ['notes' => 'Wrong amount'])->assertSessionHasNoErrors();

    expect(Payment::query()->whereNotNull('refund_of_id')->orderBy('id')->pluck('refund_of_id')->all())->toBe([$stayShare->id, $share->id]);
});
