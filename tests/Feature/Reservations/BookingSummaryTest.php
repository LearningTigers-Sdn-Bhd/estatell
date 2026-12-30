<?php

use App\Actions\CityLedger\SettleToCityLedger;
use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostCharge;
use App\Actions\Folio\PostRounding;
use App\Actions\Folio\ReverseLine;
use App\Actions\Folio\TransferLines;
use App\Actions\NightAudit\PostRoomCharges;
use App\Data\Folio\NewChargeData;
use App\Enums\BookingSummaryTitle;
use App\Enums\DefaultRoleEnum;
use App\Enums\DocumentDetailLevel;
use App\Enums\Locale;
use App\Enums\PackageUnit;
use App\Enums\PermissionEnum;
use App\Enums\PolicyScope;
use App\Enums\PricingBasis;
use App\Enums\SellUnit;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Enums\TransactionKind;
use App\Enums\UnitStatus;
use App\Models\ArInvoice;
use App\Models\BusinessDate;
use App\Models\Company;
use App\Models\Facility;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\FolioRoutingRule;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\PropertyBankAccount;
use App\Models\PropertySetting;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\ReservationUnitTaxWaiver;
use App\Models\Room;
use App\Models\RoomRevenuePolicy;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitAddOn;
use App\Models\UnitGuest;
use App\Models\UnitNight;
use App\Models\User;
use App\Services\Folio\DocumentText;
use App\Services\Folio\FolioStatement;
use App\Services\Property\PrintProfile;
use App\Services\Reservations\BookingSummary;
use App\Services\Reservations\BookingSummaryDocument;
use App\Services\Reservations\ReservationDirectory;
use App\Services\Reservations\ReservationOverview;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\SimpleExcel\SimpleExcelReader;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/**
 * An owner of a live property with an open business date (2026-10-10), the room revenue and city ledger codes and an
 * empty reservation. The room tax is 8%.
 *
 * @return array{user: User, property: Property, reservation: Reservation, room: TransactionCode}
 */
function bsSetup(): array
{
    $user = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $property = $user->property;
    $property->forceFill(['status' => 'live'])->save();
    PropertySetting::factory()->for($property)->create();
    BusinessDate::factory()->create(['property_id' => $property->id]);
    $room = TransactionCode::factory()->system(SystemTransactionCode::RoomRevenue)->create(['property_id' => $property->id]);
    TransactionCode::factory()->system(SystemTransactionCode::DirectBillPayment)->create(['property_id' => $property->id]);
    Tax::factory()->for($property)->create(['rate' => '8.00', 'rate_type' => TaxRateType::Percent, 'is_inclusive' => false, 'name' => 'Service tax 8%'])->applicableTransactionCodes()->attach($room);

    return ['user' => $user, 'property' => $property, 'reservation' => Reservation::factory()->create(['property_id' => $property->id]), 'room' => $room];
}

/** A unit of `$nights` nights from 2026-10-10 (the business date), each priced at `$amount`. */
function bsUnit(Reservation $reservation, int $nights = 3, string $amount = '100.00', ?string $roomNumber = null, bool $checkedIn = false): ReservationUnit
{
    $factory = ReservationUnit::factory()->for($reservation)->withNights();
    $unit = ($checkedIn ? $factory->checkedIn() : $factory)->create([
        'arrival_date' => '2026-10-10',
        'departure_date' => CarbonImmutable::parse('2026-10-10')->addDays($nights)->toDateString(),
    ]);
    UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['base_amount' => $amount, 'amount' => $amount]);

    if ($roomNumber !== null) {
        $room = Room::factory()->create(['property_id' => $reservation->property_id, 'room_type_id' => $unit->room_type_id, 'number' => $roomNumber]);
        UnitNight::query()->where('reservation_unit_id', $unit->id)->update(['room_id' => $room->id]);
    }

    return $unit;
}

function bsGuest(ReservationUnit $unit, string $name): void
{
    (new UnitGuest)->forceFill(['reservation_unit_id' => $unit->id, 'guest_id' => Guest::factory()->create(['property_id' => $unit->property_id, 'full_name' => $name])->id, 'is_primary' => true])->save();
}

function bsMasterFolio(array $setup): Folio
{
    $master = Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id]);
    FolioRoutingRule::factory()->toFolio($master)->create(['reservation_id' => $setup['reservation']->id]);

    return $master;
}

function bsPostNight(ReservationUnit $unit, string $date = '2026-10-10'): void
{
    app(PostRoomCharges::class)(null, $unit, CarbonImmutable::parse($date));
}

function bsCharge(array $setup, ReservationUnit $unit, string $amount = '12.00', string $description = 'Laundry'): FolioLine
{
    return app(PostCharge::class)($setup['user'], $unit, NewChargeData::from([
        'chargeItemId' => null,
        'transactionCodeId' => $setup['room']->id,
        'description' => $description,
        'quantity' => 1,
        'unitAmount' => $amount,
        'idempotencyKey' => 'manual:'.fake()->uuid(),
    ]))->line();
}

function bsPay(Folio $folio, string $amount = '50.00', string $receipt = 'R-1002'): Payment
{
    return Payment::factory()->create([
        'folio_id' => $folio->id,
        'payment_method_id' => (PaymentMethod::query()->where('property_id', $folio->property_id)->where('name', 'Bank transfer')->first() ?? PaymentMethod::factory()->create(['property_id' => $folio->property_id, 'name' => 'Bank transfer']))->id,
        'amount' => $amount,
        'receipt_number' => $receipt,
    ]);
}

function bsSummary(array $setup, bool $prices = true, bool $forPrint = false): BookingSummaryDocument
{
    return app(BookingSummary::class)->for($setup['property']->fresh(), $setup['reservation']->fresh(), $prices, $forPrint);
}

/** The sum of the Projected totals of every folio and not-started unit the folio tab shows. */
function bsProjectedSum(array $setup): string
{
    $reservation = $setup['reservation']->fresh()->load(['booker', 'creator', 'company']);
    $units = app(ReservationOverview::class)->build($reservation, true)['units'];
    $statement = app(FolioStatement::class);
    $rail = $statement->build($setup['property']->fresh()->load('settings'), $reservation, $units)['folios'];
    $sum = BigDecimal::zero();

    foreach ($rail as $item) {
        $sum = $sum->plus($statement->build($setup['property']->fresh()->load('settings'), $reservation, $units, $item->key)['folio']->projectedTotal);
    }

    return (string) $sum->toScale(2);
}

/** What the folios hold in payments, as a positive amount. */
function bsPayments(array $setup): string
{
    return (string) BigDecimal::of((string) FolioLine::query()->whereIn('folio_id', Folio::query()->where('reservation_id', $setup['reservation']->id)->pluck('id'))->where('kind', TransactionKind::Payment)->sum('amount'))->negated()->toScale(2);
}

function bsAssertConsistent(array $setup): BookingSummaryDocument
{
    $summary = bsSummary($setup);
    $payments = bsPayments($setup);

    expect($summary->lines->total)->toBe((string) BigDecimal::of(bsProjectedSum($setup))->plus($payments)->toScale(2))
        ->and($summary->balanceDue)->toBe((string) BigDecimal::of($summary->lines->total)->minus($summary->paid)->minus($summary->billed)->toScale(2))
        ->and((string) BigDecimal::of($summary->paid)->plus($summary->billed)->toScale(2))->toBe($payments);

    return $summary;
}

test('the total is the sum of the projected totals plus the payments for a single room', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 3);
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    bsPostNight($unit);
    bsPay($folio, '50.00');

    $summary = bsAssertConsistent($setup);

    expect($summary->lines->total)->toBe('324.00')
        ->and($summary->paid)->toBe('50.00')
        ->and($summary->balanceDue)->toBe('274.00');
});

test('the total holds for a master pays group', function () {
    $setup = bsSetup();
    $master = bsMasterFolio($setup);
    $one = bsUnit($setup['reservation'], 2);
    $two = bsUnit($setup['reservation'], 3, '80.00', null, true);
    bsPostNight($one);
    bsPostNight($two);
    bsCharge($setup, $two);
    bsPay($master, '100.00');

    $summary = bsAssertConsistent($setup);

    expect($summary->lines->groups)->toHaveCount(2);
});

test('the total holds for a group with a third party folio', function () {
    $setup = bsSetup();
    $company = Company::factory()->for($setup['property'])->create();
    $master = bsMasterFolio($setup);
    $one = bsUnit($setup['reservation'], 2);
    $two = bsUnit($setup['reservation'], 2);
    $party = Folio::factory()->thirdParty()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id, 'payer_company_id' => $company->id]);
    FolioRoutingRule::factory()->toFolio($party)->create(['reservation_id' => $setup['reservation']->id, 'reservation_unit_id' => $two->id]);
    bsPostNight($one);
    bsPostNight($two);
    bsPay($master, '40.00');
    bsPay($party, '60.00', 'R-2001');

    $summary = bsAssertConsistent($setup);

    expect($summary->paid)->toBe('100.00');
});

test('a booked facility shows under Other charges before and after the night audit posts it', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 3);
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    $hall = Facility::factory()->create(['property_id' => $setup['property']->id, 'name' => 'Jungle dinner']);
    $booking = FacilityBooking::factory()->create([
        'event_id' => null,
        'reservation_id' => $setup['reservation']->id,
        'property_id' => $setup['property']->id,
        'facility_id' => $hall->id,
        'folio_id' => $folio->id,
        'booking_date' => '2026-10-11',
        'quantity' => 2,
        'unit_amount' => '60.00',
    ]);

    $other = fn (BookingSummaryDocument $summary): array => collect($summary->lines->groups)->firstWhere('heading', 'Other charges')?->rows ?? [];
    $before = bsAssertConsistent($setup);

    expect($before->lines->total)->toBe('444.00')
        ->and($other($before))->toHaveCount(1)
        ->and($other($before)[0]->amount)->toBe('120.00');

    app(PostFacilityBooking::class)($setup['user'], $booking);
    $after = bsAssertConsistent($setup);

    expect($after->lines->total)->toBe('444.00')
        ->and($other($after))->toHaveCount(1);
});

test('the total holds for a reservation with a transferred charge, which shows once', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 2, '100.00', null, true);
    $unitFolio = app(CreateFolio::class)($setup['reservation'], $unit);
    $master = Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id]);
    $charge = bsCharge($setup, $unit, '30.00', 'Minibar');
    app(TransferLines::class)($setup['user'], [$charge], $master);

    $summary = bsAssertConsistent($setup);
    $texts = collect($summary->lines->groups)->flatMap(fn ($group) => collect($group->rows)->map->text())->all();

    expect(array_count_values($texts)['Minibar'])->toBe(1)
        ->and($unitFolio->lines()->count())->toBeGreaterThan(1);
});

test('paid, billed to company and the balance match the reservation list', function () {
    $setup = bsSetup();
    $company = Company::factory()->for($setup['property'])->create(['payment_terms_days' => 30, 'name' => 'Acme Sdn Bhd']);
    $setup['reservation']->forceFill(['company_id' => $company->id])->save();
    $folio = Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id, 'payer_company_id' => $company->id]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'amount' => '100.00', 'unit_amount' => '100.00', 'posting_date' => '2026-10-10']);
    bsPay($folio, '20.00');
    $refunded = bsPay($folio, '40.00', 'R-1003');
    $refund = FolioLine::factory()->create(['folio_id' => $folio->id, 'kind' => TransactionKind::Payment, 'description' => 'Refund', 'amount' => '10.00', 'unit_amount' => '10.00', 'posting_date' => '2026-10-10']);
    Payment::factory()->create(['folio_id' => $folio->id, 'payment_method_id' => $refunded->payment_method_id, 'amount' => '10.00', 'refund_of_id' => $refunded->id, 'folio_line_id' => $refund->id, 'receipt_number' => null]);
    expect(app(SettleToCityLedger::class)($setup['user'], $folio->fresh())->refusal)->toBeNull();
    $other = Folio::factory()->thirdParty()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id]);
    FolioLine::factory()->create(['folio_id' => $other->id, 'amount' => '30.00', 'unit_amount' => '30.00', 'posting_date' => '2026-10-10']);

    $summary = bsSummary($setup);
    $row = app(ReservationDirectory::class)->paginate($setup['property'], Request::create('/', 'GET', ['filter' => ['stay' => 'all']]))->getCollection()->firstWhere('id', $setup['reservation']->id);

    expect([(float) $row->paid, (float) $row->billed, (float) $row->balance])->toBe([50.0, 50.0, 30.0])
        ->and([$summary->paid, $summary->billed, $summary->balanceDue])->toBe(['50.00', '50.00', '30.00']);
});

test('payments list the receipt and method, a refund on its own row and the city ledger line with its invoice', function () {
    $setup = bsSetup();
    $company = Company::factory()->for($setup['property'])->create(['payment_terms_days' => 30, 'name' => 'Acme Sdn Bhd']);
    $folio = Folio::factory()->master()->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id, 'payer_company_id' => $company->id]);
    FolioLine::factory()->create(['folio_id' => $folio->id, 'amount' => '100.00', 'unit_amount' => '100.00', 'posting_date' => '2026-10-10']);
    $payment = bsPay($folio, '40.00');
    $refund = FolioLine::factory()->create(['folio_id' => $folio->id, 'kind' => TransactionKind::Payment, 'description' => 'Refund', 'amount' => '10.00', 'unit_amount' => '10.00', 'posting_date' => '2026-10-10']);
    Payment::factory()->create(['folio_id' => $folio->id, 'payment_method_id' => $payment->payment_method_id, 'amount' => '10.00', 'refund_of_id' => $payment->id, 'folio_line_id' => $refund->id, 'receipt_number' => null]);
    expect(app(SettleToCityLedger::class)($setup['user'], $folio->fresh())->refusal)->toBeNull();
    $invoice = ArInvoice::query()->where('folio_id', $folio->id)->sole();

    $summary = bsSummary($setup);

    expect(collect($summary->payments)->map(fn ($row) => [$row->receiptNumber, $row->text, $row->amount])->all())->toEqualCanonicalizing([
        ['R-1002', 'Bank transfer', '-40.00'],
        [null, 'Refund, Bank transfer', '10.00'],
        [null, 'Billed to Acme Sdn Bhd, invoice '.$invoice->number, '-70.00'],
    ])
        ->and($summary->strip)->toHaveCount(2);
});

test('a reservation with no payments has no payments section', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);

    $summary = bsSummary($setup);

    expect($summary->payments)->toBe([])
        ->and($summary->paid)->toBe('0.00')
        ->and($summary->balanceDue)->toBe('108.00');
});

test('a reversed line and its reversal are left out and a cancelled unit shows its fee', function () {
    $setup = bsSetup();
    $kept = bsUnit($setup['reservation'], 1, '100.00', null, true);
    $cancelled = ReservationUnit::factory()->for($setup['reservation'])->cancelled()->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    bsGuest($cancelled, 'Lee Mei Ling');
    $mistake = bsCharge($setup, $kept, '25.00', 'Wrong charge');
    app(ReverseLine::class)($setup['user'], $mistake);
    $folio = Folio::factory()->forUnit($cancelled)->create(['property_id' => $setup['property']->id, 'reservation_id' => $setup['reservation']->id]);
    $fee = FolioLine::factory()->create(['folio_id' => $folio->id, 'description' => 'Cancellation fee', 'amount' => '70.00', 'unit_amount' => '70.00', 'source_type' => $cancelled->getMorphClass(), 'source_id' => $cancelled->id, 'posting_date' => '2026-10-10']);

    $summary = bsSummary($setup);
    $headings = collect($summary->lines->groups)->map->heading->all();
    $texts = collect($summary->lines->groups)->flatMap(fn ($group) => collect($group->rows)->map->text())->all();

    expect($texts)->not->toContain('Wrong charge')
        ->and($texts)->toContain('Cancellation fee')
        ->and($headings)->toContain($cancelled->roomType->name.' (Cancelled), Lee Mei Ling')
        ->and($summary->rooms)->toHaveCount(2)
        ->and($fee->exists)->toBeTrue();
});

test('a posted night and scheduled nights at the same price merge into one row', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 3);
    app(CreateFolio::class)($setup['reservation'], $unit);
    bsPostNight($unit);

    $rows = collect(bsSummary($setup)->lines->groups[0]->rows);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->text())->toBe($unit->ratePlan->name.', 3 nights × 100.00')
        ->and($rows[0]->amount)->toBe('300.00');
});

test('the room column shows for two units and not for one when the grouping is off', function () {
    $setup = bsSetup();
    $setup['property']->bookingSummarySetting->forceFill(['show_unit_on_lines' => false])->save();
    $one = bsUnit($setup['reservation'], 2, '100.00', '103');
    $summary = bsSummary($setup);

    expect($summary->lines->showRoomColumn)->toBeFalse();

    bsUnit($setup['reservation'], 2, '90.00', '104');
    $summary = bsSummary($setup);

    expect($summary->lines->showRoomColumn)->toBeTrue()
        ->and(collect($summary->lines->groups[0]->rows)->pluck('room')->unique()->sort()->values()->all())->toBe(['103', '104'])
        ->and($one->exists)->toBeTrue();
});

test('rooms and group headings name the room and the primary guest, and an unassigned unit shows its room type', function () {
    $setup = bsSetup();
    $assigned = bsUnit($setup['reservation'], 2, '100.00', '103');
    bsGuest($assigned, 'Tan Wei Ming');
    $assigned->forceFill(['adults' => 2])->save();
    $open = bsUnit($setup['reservation'], 2);

    $summary = bsSummary($setup);

    expect([$summary->rooms[0]->dates, $summary->rooms[0]->name, $summary->rooms[0]->detail, $summary->rooms[0]->quantity])->toBe(['10–12 Oct', 'Room 103, '.$assigned->roomType->name, 'Tan Wei Ming', '2 adults'])
        ->and($summary->rooms[1]->name)->toBe($open->roomType->name)
        ->and(collect($summary->lines->groups)->map->heading->all())->toBe(['Room 103, Tan Wei Ming', $open->roomType->name]);
});

test('the info strip leaves out an empty cell and shows the company, the stay and the reference', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 3);

    $plain = bsSummary($setup);
    $labels = collect($plain->strip)->pluck('label')->all();

    expect($labels)->toBe(['Bill to', 'Stay', 'Booked on'])
        ->and($plain->strip[0]['value'])->toBe($setup['reservation']->booker->full_name)
        ->and($plain->strip[1]['value'])->toBe('10–13 Oct 2026, 3 nights');

    $company = Company::factory()->for($setup['property'])->create(['name' => 'Acme Sdn Bhd']);
    $setup['reservation']->forceFill(['company_id' => $company->id, 'external_reference' => 'PO-7781'])->save();
    $full = bsSummary($setup);

    expect(collect($full->strip)->pluck('value', 'label')->all())->toMatchArray(['Bill to' => 'Acme Sdn Bhd', 'Your ref' => 'PO-7781']);
});

test('a company-paid summary names the first guest and counts the others once', function () {
    $setup = bsSetup();
    $setup['reservation']->forceFill(['company_id' => Company::factory()->for($setup['property'])->create()->id])->save();
    $first = bsUnit($setup['reservation']);
    $second = bsUnit($setup['reservation']);
    $guestCell = fn (bool $prices = true): ?string => collect(bsSummary($setup, $prices)->strip)->firstWhere('label', 'Guest')['value'] ?? null;
    $attach = fn (ReservationUnit $unit, Guest $guest, bool $primary): bool => (new UnitGuest)->forceFill(['reservation_unit_id' => $unit->id, 'guest_id' => $guest->id, 'is_primary' => $primary])->save();
    $anna = Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Anna Weber']);

    expect($guestCell())->toBeNull()
        ->and(collect(bsSummary($setup)->strip)->firstWhere('label', 'Booked by')['value'])->toBe($setup['reservation']->booker->full_name);

    $attach($first, Guest::factory()->create(['property_id' => $setup['property']->id, 'full_name' => 'Ben Weber']), false);
    $attach($first, $anna, true);
    $attach($second, $anna, true);

    expect($guestCell())->toBe('Anna Weber +1 more');

    $attach($second, Guest::factory()->create(['property_id' => $setup['property']->id]), false);

    expect($guestCell())->toBe('Anna Weber +2 more')
        ->and($guestCell(false))->toBe('Anna Weber +2 more')
        ->and(collect(bsSummary($setup)->strip)->pluck('label')->all())->toBe(['Bill to', 'Stay', 'Booked on', 'Guest']);
});

test('the Guest cell shows one name alone, and never without a company or for a cancelled room', function () {
    $setup = bsSetup();
    bsGuest(bsUnit($setup['reservation']), 'Anna Weber');
    $cancelled = bsUnit($setup['reservation']);
    bsGuest($cancelled, 'Carl Weber');
    $cancelled->forceFill(['status' => UnitStatus::Cancelled])->save();

    expect(collect(bsSummary($setup)->strip)->pluck('label')->all())->not->toContain('Guest');

    $setup['reservation']->forceFill(['company_id' => Company::factory()->for($setup['property'])->create()->id])->save();

    expect(collect(bsSummary($setup)->strip)->pluck('value', 'label')->get('Guest'))->toBe('Anna Weber');
});

test('the bill-to address and the company tax numbers print under the payer by default, each by its own switch', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    $setup['reservation']->booker->forceFill(['address_line1' => '12 Jalan Bunga', 'address_line2' => null, 'postal_code' => '88000', 'city' => 'Kota Kinabalu', 'state' => 'Sabah', 'country_code' => 'MY'])->save();
    $settings = $setup['property']->bookingSummarySetting;

    expect(bsSummary($setup)->strip[0]['lines'])->toBe(['12 Jalan Bunga', '88000 Kota Kinabalu', 'Sabah', 'Malaysia']);

    $company = Company::factory()->for($setup['property'])->create([
        'name' => 'Acme Sdn Bhd', 'billing_address_line1' => 'Level 5, Menara Acme', 'billing_address_line2' => null, 'billing_postal_code' => '88000',
        'billing_city' => 'Kota Kinabalu', 'billing_state_code' => null, 'billing_country_code' => 'MY', 'brn' => '202301012345', 'tin' => null, 'sst_registration_number' => 'W10-1808-32000123',
    ]);
    $setup['reservation']->forceFill(['company_id' => $company->id])->save();

    expect(bsSummary($setup)->strip[0]['lines'])->toBe(['Level 5, Menara Acme', '88000 Kota Kinabalu', 'Malaysia', 'Registration no. 202301012345', 'SST no. W10-1808-32000123'])
        ->and(bsSummary($setup, false)->strip[0]['lines'])->toHaveCount(5);

    $settings->forceFill(['show_bill_to_address' => false])->save();

    expect(bsSummary($setup)->strip[0]['lines'])->toBe(['Registration no. 202301012345', 'SST no. W10-1808-32000123']);

    $settings->forceFill(['show_bill_to_address' => true, 'show_company_tax_numbers' => false])->save();
    $html = view('pdf.booking-summary', ['summary' => bsSummary($setup, forPrint: true), 'print' => app(PrintProfile::class)->for($setup['property']->fresh())])->render();

    expect($html)->toContain('Level 5, Menara Acme')->not->toContain('W10-1808-32000123');

    $settings->forceFill(['show_bill_to_address' => false])->save();

    expect(bsSummary($setup)->strip[0]['lines'])->toBe([]);
});

test('a booker with only a country prints the name alone, and tax numbers never print for a guest', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    $setup['reservation']->booker->forceFill(['address_line1' => null, 'address_line2' => null, 'postal_code' => null, 'city' => null, 'state' => null, 'country_code' => 'MY'])->save();
    $setup['property']->bookingSummarySetting->forceFill(['show_bill_to_address' => true, 'show_company_tax_numbers' => true])->save();

    expect(bsSummary($setup)->strip[0]['lines'])->toBe([]);
});

test('the cancellation policy follows the language and falls back to English', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    RoomRevenuePolicy::factory()->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::FirstNight)->create(['property_id' => $setup['property']->id, 'text_en' => 'Free until 2 days before.', 'text_ms' => 'Percuma sehingga 2 hari.']);
    RoomRevenuePolicy::factory()->forCode(SystemTransactionCode::NoShowRevenue, PolicyScope::FirstNight)->create(['property_id' => $setup['property']->id, 'text_en' => 'No-show pays one night.', 'text_ms' => '']);

    expect(bsSummary($setup)->cancellationPolicy)->toBe(['Free until 2 days before.', 'No-show pays one night.']);

    $setup['property']->settings->forceFill(['default_locale' => Locale::Malay])->save();

    expect(bsSummary($setup)->cancellationPolicy)->toBe(['Percuma sehingga 2 hari.', 'No-show pays one night.']);

    $setup['property']->bookingSummarySetting->forceFill(['show_cancellation_policy' => false])->save();

    expect(bsSummary($setup)->cancellationPolicy)->toBe([]);
});

test('payment details and the amount in words print under the balance when switched on', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);

    expect(bsSummary($setup)->paymentDetails)->toBeNull()
        ->and(bsSummary($setup)->balanceInWords)->toBeNull();

    $setup['property']->printSetting->forceFill(['bank_details' => 'Maybank 5141 2233 4455'])->save();
    $setup['property']->bookingSummarySetting->forceFill(['show_amount_in_words' => true])->save();
    $summary = bsSummary($setup);

    expect($summary->paymentDetails)->toBe('Maybank 5141 2233 4455')
        ->and($summary->bankAccounts)->toBe([])
        ->and($summary->balanceInWords)->toBe('Ringgit Malaysia one hundred and eight only');

    PropertyBankAccount::factory()->for($setup['property'])->create(['bank_name' => 'CIMB Bank', 'account_name' => 'Seaview Hospitality Sdn Bhd', 'account_number' => '8001 2233 44', 'swift_code' => 'CIBBMYKL']);

    expect(bsSummary($setup, forPrint: true)->bankAccounts)->toBe(['CIMB Bank, Seaview Hospitality Sdn Bhd, 8001 2233 44, SWIFT CIBBMYKL'])
        ->and(bsSummary($setup)->bankAccounts)->toBe([]);

    $setup['property']->bookingSummarySetting->forceFill(['show_payment_details' => false])->save();
    $hidden = bsSummary($setup, forPrint: true);

    expect($hidden->paymentDetails)->toBeNull()
        ->and($hidden->bankAccounts)->toBe([])
        ->and($hidden->balanceInWords)->toBe('Ringgit Malaysia one hundred and eight only');
});

test('the booking summary reads its own switches, not the invoice ones', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 3, '100.00', '103');
    $setup['property']->printSetting->forceFill(['nightly_breakdown' => true, 'tax_breakdown' => false, 'show_amount_in_words' => true])->save();
    $summary = bsSummary($setup);

    expect($summary->lines->groups[0]->rows)->toHaveCount(1)
        ->and($summary->lines->taxBreakdown)->toBeTrue()
        ->and($summary->balanceInWords)->toBeNull();

    $setup['property']->bookingSummarySetting->forceFill(['detail_level' => 'detailed', 'tax_breakdown' => false])->save();
    $summary = bsSummary($setup);

    expect($summary->lines->groups[0]->rows)->toHaveCount(3)
        ->and($summary->lines->taxBreakdown)->toBeFalse();
});

test('the Summary level prints one row per unit with its room type and nights', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 3, '100.00', '103', true);
    app(CreateFolio::class)($setup['reservation'], $unit);
    bsCharge($setup, $unit, '40.00', 'Laundry');
    $setup['property']->bookingSummarySetting->forceFill(['detail_level' => 'summary'])->save();
    $summary = bsSummary($setup);
    $row = $summary->lines->groups[0]->rows[0];

    expect($summary->lines->groups)->toHaveCount(1)
        ->and($summary->lines->groups[0]->heading)->toBeNull()
        ->and($summary->lines->groups[0]->rows)->toHaveCount(1)
        ->and($row->text())->toBe('Room 103, '.$unit->roomType->name.', 3 nights')
        ->and($row->amount)->toBe('340.00');
});

test('a balance below zero is a credit', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 1);
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    bsPay($folio, '150.00');

    expect(bsSummary($setup)->balanceDue)->toBe('-42.00');
});

test('without prices no amount is held, and the request is ignored without a company', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 2);
    $setup['property']->printSetting->forceFill(['bank_details' => 'Maybank 5141'])->save();
    PropertyBankAccount::factory()->for($setup['property'])->create();

    expect(bsSummary($setup, false)->showPrices)->toBeTrue();

    $company = Company::factory()->for($setup['property'])->create();
    $setup['reservation']->forceFill(['company_id' => $company->id])->save();
    $plain = bsSummary($setup, false, forPrint: true);

    expect($plain->showPrices)->toBeFalse()
        ->and($plain->lines)->toBeNull()
        ->and($plain->payments)->toBe([])
        ->and([$plain->paid, $plain->billed, $plain->balanceDue, $plain->balanceInWords, $plain->paymentDetails])->each->toBeNull()
        ->and($plain->bankAccounts)->toBe([])
        ->and($plain->rooms)->toHaveCount(1);
});

test('the rooms name the rate plan at the Summary level only, and never without prices', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 2);
    $company = Company::factory()->for($setup['property'])->create();
    $setup['reservation']->forceFill(['company_id' => $company->id])->save();
    $plan = $unit->ratePlan->name;

    expect(bsSummary($setup)->rooms[0]->note)->toBeNull();

    $setup['property']->bookingSummarySetting->forceFill(['detail_level' => DocumentDetailLevel::Summary])->save();

    expect(bsSummary($setup)->rooms[0]->note)->toBe($plan)
        ->and(bsSummary($setup, false)->rooms[0]->note)->toBeNull();
});

test('the print puts the room and guest under the charge, each tax on its own row, and no middle dot under the letterhead', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 2, '100.00', '103');
    bsGuest($unit, 'Tan Wei Ming');
    $setup['property']->forceFill(['country_code' => 'MY'])->save();
    bsForeignTax($setup);
    Guest::query()->update(['nationality_code' => 'DE']);

    $html = view('pdf.booking-summary', [
        'summary' => bsSummary($setup, forPrint: true),
        'trip' => null,
        'print' => app(PrintProfile::class)->for($setup['property']->fresh()),
    ])->render();
    $content = substr($html, (int) strpos($html, 'Bill to'));

    expect(preg_replace('/\s+/', ' ', strip_tags($content)))
        ->toContain($unit->ratePlan->name.' Room 103, Tan Wei Ming 2 100.00 200.00')
        ->toContain('Service tax 8%', 'Visitor levy', 'Total', 'Balance due')
        ->not->toContain('·');
});

test('the summary prints no tax numbers', function () {
    $setup = bsSetup();
    Tax::query()->where('property_id', $setup['property']->id)->update(['registration_number' => 'W10-1808']);
    $unit = bsUnit($setup['reservation'], 1, '100.00', null, true);
    app(CreateFolio::class)($setup['reservation'], $unit);
    bsPostNight($unit);

    expect(collect(bsSummary($setup)->lines->taxes)->flatMap(fn ($tax) => $tax->numbers)->all())->toBe([]);
});

test('the summary of a cancelled reservation is stamped', function () {
    $setup = bsSetup();
    $setup['reservation']->forceFill(['status' => 'cancelled'])->save();

    expect(bsSummary($setup)->stamp)->toBe('CANCELLED');
});

test('the PDF streams inline under the reservation reference', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    $url = route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk()->assertHeader('content-type', 'application/pdf');

    expect($response->headers->get('content-disposition'))->toContain('inline')->toContain('proforma-invoice-'.$setup['reservation']->reference.'.pdf');
});

test('the chosen title prints with "Not a tax invoice", names the file and the print menu', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    $setup['property']->bookingSummarySetting->forceFill(['title' => BookingSummaryTitle::ProformaInvoice])->save();
    $url = route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();
    $summary = bsSummary($setup, forPrint: true);
    $html = view('pdf.booking-summary', ['summary' => $summary, 'print' => app(PrintProfile::class)->for($setup['property']->fresh())])->render();

    expect($response->headers->get('content-disposition'))->toContain('proforma-invoice-'.$setup['reservation']->reference.'.pdf')
        ->and($summary->title)->toBe('Proforma invoice')
        ->and($html)->toContain('Proforma invoice')
        ->and($html)->toContain('Not a tax invoice')
        ->and($html)->not->toContain('Booking summary');

    $this->actingAs($setup['user'])
        ->get(route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertInertia(fn (Assert $page) => $page->where('bookingSummaryTitle', 'Proforma invoice'));
});

test('the PDF prints with every section filled', function () {
    $setup = bsSetup();
    $company = Company::factory()->for($setup['property'])->create();
    $setup['reservation']->forceFill(['company_id' => $company->id, 'external_reference' => 'PO-1', 'status' => 'cancelled'])->save();
    $setup['property']->printSetting->forceFill(['bank_details' => 'Maybank'])->save();
    $setup['property']->bookingSummarySetting->forceFill(['show_amount_in_words' => true])->save();
    PropertyBankAccount::factory()->for($setup['property'])->create(['swift_code' => 'MBBEMYKL']);
    $unit = bsUnit($setup['reservation'], 2, '100.00', '103');
    bsGuest($unit, 'Tan Wei Ming');
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    bsPay($folio, '50.00');
    RoomRevenuePolicy::factory()->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::FirstNight)->create(['property_id' => $setup['property']->id]);
    $url = route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $this->actingAs($setup['user'])->get($url)->assertOk();
    $this->actingAs($setup['user'])->get($url.'?prices=0')->assertOk();
});

test('a user without reservations.view gets a 403 and another property gets a 404', function () {
    $setup = bsSetup();
    $url = route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
    $stranger = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = Reservation::factory()->create(['property_id' => $stranger->property_id]);
    $housekeeper = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['property']->id]);

    $this->actingAs($housekeeper)->get($url)->assertForbidden();
    $this->actingAs($setup['user'])->get(route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $other->id]))->assertNotFound();

    expect(PermissionEnum::ReservationsView->value)->toBe('reservations.view');
});

test('a reservation of no-shows is stamped, lists every unit and prints no total or balance without charges', function () {
    $setup = bsSetup();
    ReservationUnit::factory()->for($setup['reservation'])->noShow()->count(2)->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);

    $summary = bsSummary($setup);

    expect($summary->stamp)->toBe('NO-SHOW')
        ->and($summary->rooms)->toHaveCount(2)
        ->and(collect($summary->rooms)->pluck('name'))->each->toEndWith('(No-show)')
        ->and($summary->hasCharges())->toBeFalse()
        ->and($summary->balanceDue)->toBeNull();

    $url = route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
    $this->actingAs($setup['user'])->get($url)->assertOk();
});

test('no-shows with a payment held print the balance as a credit', function () {
    $setup = bsSetup();
    $unit = ReservationUnit::factory()->for($setup['reservation'])->noShow()->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);
    bsPay(app(CreateFolio::class)($setup['reservation'], $unit), '50.00');

    $summary = bsSummary($setup);

    expect($summary->hasCharges())->toBeFalse()
        ->and($summary->balanceDue)->toBe('-50.00')
        ->and($summary->payments)->toHaveCount(1);
});

test('a mixed reservation has no stamp and the no-show unit shows its status', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation'], 1);
    ReservationUnit::factory()->for($setup['reservation'])->noShow()->create(['arrival_date' => '2026-10-10', 'departure_date' => '2026-10-12']);

    $summary = bsSummary($setup);

    expect($summary->stamp)->toBeNull()
        ->and($summary->rooms)->toHaveCount(2)
        ->and($summary->rooms[0]->name)->not->toContain('No-show')
        ->and($summary->rooms[1]->name)->toEndWith('(No-show)');
});

test('the printed summary notes each waived tax once, and the page summary reads no waivers', function () {
    $setup = bsSetup();
    $tax = Tax::query()->where('property_id', $setup['property']->id)->sole();
    $first = bsUnit($setup['reservation']);
    $second = bsUnit($setup['reservation']);
    $third = bsUnit($setup['reservation']);
    ReservationUnitTaxWaiver::factory()->create(['reservation_unit_id' => $first->id, 'tax_id' => $tax->id, 'paid_to' => 'Trip.com', 'reference' => '1128000012345678']);
    ReservationUnitTaxWaiver::factory()->create(['reservation_unit_id' => $second->id, 'tax_id' => $tax->id, 'paid_to' => 'Trip.com', 'reference' => '1128000012345678']);
    ReservationUnitTaxWaiver::factory()->guestReceipt()->create(['reservation_unit_id' => $third->id, 'tax_id' => $tax->id, 'reference' => 'TTX-88231']);

    expect(bsSummary($setup, forPrint: true)->taxNotes)->toBe([
        'Service tax 8% paid by Trip.com (ref 1128000012345678).',
        'Service tax 8% paid by the guest (receipt TTX-88231).',
    ])
        ->and(bsSummary($setup)->taxNotes)->toBe([]);
});

/** A foreign-only tax of 10.00 a night on the room, next to the 8% tax of `bsSetup()`. */
function bsForeignTax(array $setup, array $attributes = []): Tax
{
    $tax = Tax::factory()->for($setup['property'])->create(['rate' => '10.00', 'rate_type' => TaxRateType::Flat, 'is_inclusive' => false, 'foreign_guests_only' => true, 'name' => 'Visitor levy', ...$attributes]);
    $tax->applicableTransactionCodes()->attach($setup['room']);

    return $tax;
}

test('a missing nationality leaves out only the foreign-guest tax, with a note', function (?string $nationality, string $total, array $taxes, array $notes) {
    $setup = bsSetup();
    $setup['property']->forceFill(['country_code' => 'MY'])->save();
    bsForeignTax($setup);
    bsUnit($setup['reservation'], 2);
    $setup['reservation']->booker->update(['nationality_code' => $nationality]);

    $summary = bsSummary($setup, forPrint: true);

    expect($summary->total())->toBe($total)
        ->and($summary->balanceDue)->toBe($total)
        ->and(collect($summary->lines->taxes)->pluck('label')->all())->toBe($taxes)
        ->and($summary->taxNotes)->toBe($notes);
})->with([
    'no nationality' => [null, '216.00', ['Service tax 8%'], ['Visitor levy not included: guest nationality missing.']],
    'a local guest' => ['MY', '216.00', ['Service tax 8%', 'Visitor levy'], []],
    'a foreign guest' => ['DE', '236.00', ['Service tax 8%', 'Visitor levy'], []],
]);

test('no note names a foreign-guest tax that is waived, disabled or on no charge of the stay', function (Closure $change) {
    $setup = bsSetup();
    $tax = bsForeignTax($setup);
    $unit = bsUnit($setup['reservation']);
    $setup['reservation']->booker->update(['nationality_code' => null]);
    $change($tax, $unit);

    expect(collect(bsSummary($setup, forPrint: true)->taxNotes)->filter(fn (string $note): bool => str_contains($note, 'not included'))->all())->toBe([]);
})->with([
    'waived' => [fn (Tax $tax, ReservationUnit $unit) => ReservationUnitTaxWaiver::factory()->create(['reservation_unit_id' => $unit->id, 'tax_id' => $tax->id])],
    'disabled' => [fn (Tax $tax, ReservationUnit $unit) => $tax->update(['enabled' => false])],
    'on another charge' => [fn (Tax $tax, ReservationUnit $unit) => $tax->applicableTransactionCodes()->detach()],
]);

test('a dorm bed gets the missing nationality note only for a tax that beds pay', function (?string $bedRate, array $notes) {
    $setup = bsSetup();
    bsForeignTax($setup, ['bed_rate' => $bedRate]);
    bsUnit($setup['reservation'], 1)->roomType->update(['sell_unit' => SellUnit::Bed]);
    $setup['reservation']->booker->update(['nationality_code' => null]);

    expect(bsSummary($setup, forPrint: true)->taxNotes)->toBe($notes);
})->with([
    'beds are left out' => ['0.00', []],
    'beds pay their own rate' => ['5.00', ['Visitor levy not included: guest nationality missing.']],
    'beds pay like a room' => [null, ['Visitor levy not included: guest nationality missing.']],
]);

test('an add-on keeps its normal tax while the nationality is missing', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 1);
    $addOn = UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'quantity' => 1, 'unit_amount' => '50.00', 'service_date' => '2026-10-10']);
    $code = $addOn->chargeItem->transactionCode;
    Tax::query()->where('property_id', $setup['property']->id)->sole()->applicableTransactionCodes()->attach($code);
    bsForeignTax($setup)->applicableTransactionCodes()->sync([$code->id]);
    $setup['reservation']->booker->update(['nationality_code' => null]);

    $summary = bsSummary($setup, forPrint: true);

    expect($summary->total())->toBe('162.00')
        ->and($summary->taxNotes)->toBe(['Visitor levy not included: guest nationality missing.']);
});

/**
 * The rows of the downloaded booking summary Excel, each a list of cell values.
 *
 * @return list<list<mixed>>
 */
function bsExcelRows(TestResponse $response): array
{
    $copy = sys_get_temp_dir().'/'.uniqid('booking-summary-').'.xlsx';
    copy($response->baseResponse->getFile()->getPathname(), $copy);

    return SimpleExcelReader::create($copy)->noHeaderRow()->getRows()->map(fn (array $row): array => array_values($row))->all();
}

test('the Excel download holds the header, the charges, the total, the payments and the balance of the PDF', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 2, '100.00', '103', true);
    bsGuest($unit, 'Tan Wei Ming');
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    bsCharge($setup, $unit, '12.00', 'Laundry');
    bsPay($folio, '50.00');
    $summary = bsSummary($setup);
    $currency = $summary->currency->getCurrencyCode();
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();
    $rows = bsExcelRows($response);
    $byLabel = fn (string $label): array => collect($rows)->first(fn (array $row): bool => in_array($label, $row, true));
    $amount = fn (string $label): mixed => collect($byLabel($label))->last();

    expect($response->headers->get('content-disposition'))->toContain('attachment')->toContain('proforma-invoice-'.$setup['reservation']->reference.'.xlsx')
        ->and($rows[0][0])->toBe($setup['property']->name)
        ->and(collect($rows)->take(4)->map(fn (array $row): mixed => last($row))->all())->toBe(['Proforma invoice', $setup['reservation']->reference, 'As at '.$summary->asAt->format('j M Y, H:i'), 'Not a tax invoice'])
        ->and($byLabel('Pax'))->toContain('Date', 'Room', 'Guest')
        ->and($byLabel('Room 103, '.$unit->roomType->name))->toContain('Tan Wei Ming')
        ->and($amount('Laundry'))->toEqual(12)
        ->and($byLabel('Unit price'))->toContain('Qty', 'Total')->not->toContain('Tax rate')
        ->and($amount('Total amount '.$currency))->toEqual((float) $summary->lines->total)
        ->and($byLabel('Bank transfer'))->toContain('R-1002')
        ->and($amount('Bank transfer'))->toEqual(-50)
        ->and($amount('Balance due '.$currency))->toEqual((float) $summary->balanceDue);
});

/** One file inside the downloaded Excel, or false when it is not there. */
function bsExcelPart(TestResponse $response, string $name): string|false
{
    $zip = new ZipArchive;
    $zip->open($response->baseResponse->getFile()->getPathname());
    $part = $zip->getFromName($name);
    $zip->close();

    return $part;
}

test('the Excel has the logo, property details, rooms, policy and payment details of the PDF, with no merged cell', function () {
    $setup = bsSetup();
    $setup['property']->update(['contact_phone' => '+60 89 000 000', 'contact_email' => 'stay@example.test']);
    $setup['property']->printSetting->update(['show_logo' => true, 'show_contact' => true, 'footer_text' => 'Thank you for staying']);
    $setup['property']->addMedia(UploadedFile::fake()->image('logo.png', 192, 64))->toMediaCollection(Property::LOGO);
    $unit = bsUnit($setup['reservation'], 1, '100.00', '103', true);
    bsCharge($setup, $unit);
    $summary = bsSummary($setup, forPrint: true);
    $this->mock(BookingSummary::class)->shouldReceive('for')->andReturn(new BookingSummaryDocument(...[
        ...get_object_vars($summary),
        'cancellationPolicy' => [str_repeat('Free cancellation until seven days before arrival. ', 6)."\nSecond line"],
        'paymentDetails' => 'Pay by bank transfer',
        'bankAccounts' => ['Example Bank · 000-111'],
        'balanceInWords' => 'Ringgit Malaysia one hundred only',
    ]));
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();
    $first = collect(bsExcelRows($response))->map(fn (array $row): mixed => $row[0] ?? null);
    $sheet = bsExcelPart($response, 'xl/worksheets/sheet1.xml');
    $policy = $first->slice($first->search('Cancellation policy') + 1, $first->search('Payment details') - $first->search('Cancellation policy') - 1);

    expect($first->filter()->values()->all())->toContain($setup['property']->name, '+60 89 000 000 · stay@example.test', 'Rooms', 'Charges', 'Ringgit Malaysia one hundred only', 'Example Bank · 000-111', 'Pay by bank transfer', 'Thank you for staying')
        ->and($policy->count())->toBeGreaterThan(2)
        ->and($policy->last())->toBe('Second line')
        ->and(bsExcelPart($response, 'xl/drawings/drawing1.xml'))->toContain('<xdr:ext cx="'.(96 * 9525).'" cy="'.(32 * 9525).'"/>')
        ->and($sheet)->toContain('showGridLines="false"')->not->toContain('<mergeCell');
});

test('the Excel shares its styles, so more charges add no fonts', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 1, '100.00', '103', true);
    bsCharge($setup, $unit);
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
    $fonts = fn (): int => substr_count((string) bsExcelPart($this->actingAs($setup['user'])->get($url)->assertOk(), 'xl/styles.xml'), '<font>');
    $before = $fonts();

    foreach (range(1, 5) as $number) {
        bsCharge($setup, $unit, '12.00', 'Laundry '.$number);
    }

    expect($fonts())->toBe($before);
});

test('the Excel skips a logo file that is not a readable image', function () {
    $setup = bsSetup();
    $setup['property']->printSetting->update(['show_logo' => true]);
    $logo = $setup['property']->addMedia(UploadedFile::fake()->image('logo.png'))->toMediaCollection(Property::LOGO);
    file_put_contents($logo->getPath(), 'not an image');
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();

    expect(bsExcelPart($response, 'xl/drawings/drawing1.xml'))->toBeFalse()
        ->and(bsExcelRows($response)[0][0])->toBe($setup['property']->name);
});

test('the Excel has no image without a logo', function () {
    $setup = bsSetup();
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();

    expect(bsExcelPart($response, 'xl/drawings/drawing1.xml'))->toBeFalse()
        ->and(collect(bsExcelRows($response))->flatten())->toContain('No charges');
});

test('the Excel keeps hotel text that starts with "=" as text, never a formula', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 1, '100.00', null, true);
    bsCharge($setup, $unit, '12.00', '=1+1');
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $response = $this->actingAs($setup['user'])->get($url)->assertOk();
    $sheet = bsExcelPart($response, 'xl/worksheets/sheet1.xml');

    expect($sheet)->toContain('t="inlineStr"><is><t>=1+1</t>')
        ->and($sheet)->not->toContain('<f>');
});

test('the Excel download needs reservations.view and stays inside the property', function () {
    $setup = bsSetup();
    $url = route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
    $stranger = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = Reservation::factory()->create(['property_id' => $stranger->property_id]);
    $housekeeper = User::factory()->withRole(DefaultRoleEnum::Housekeeping)->create(['property_id' => $setup['property']->id]);

    $this->actingAs($housekeeper)->get($url)->assertForbidden();
    $this->actingAs($setup['user'])->get(route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $other->id]))->assertNotFound();
});

/** The print of the setup's reservation with the tax columns on. */
function bsTaxColumns(array $setup): BookingSummaryDocument
{
    $setup['property']->bookingSummarySetting->update(['show_tax_columns' => true]);

    return bsSummary($setup, forPrint: true);
}

/** @return list<array{0: string, 1: string}> */
function bsTotalTaxes(BookingSummaryDocument $summary): array
{
    return array_map(fn ($tax): array => [$tax->label, $tax->amount], $summary->totals->taxes);
}

test('every print has the quantity, unit price and totals block, and the switch adds only the tax columns', function () {
    $setup = bsSetup();
    bsUnit($setup['reservation']);
    $plain = bsSummary($setup, forPrint: true);
    $taxed = bsTaxColumns($setup);
    $cells = fn (BookingSummaryDocument $summary): array => array_map(fn ($row): array => [$row->tax->quantity, $row->tax->unitPrice(), $row->tax->net], $summary->lines->groups[0]->rows);

    expect($plain->lines->amountColumns->hasTax)->toBeFalse()
        ->and($plain->lines->amountColumns->totalExcluding())->toBe('Total')
        ->and($taxed->lines->amountColumns->hasTax)->toBeTrue()
        ->and($cells($plain))->toBe([[3, '100.00', '300.00']])->toBe($cells($taxed))
        ->and($plain->totals)->toEqual($taxed->totals)
        ->and(bsSummary($setup)->totals)->toBeNull()
        ->and(bsSummary($setup)->lines->amountColumns)->toBeNull();
});

test('the guest copy has the same lines and totals, without the bank accounts and tax notes', function () {
    $setup = bsSetup();
    $setup['property']->forceFill(['country_code' => 'MY'])->save();
    bsForeignTax($setup);
    bsUnit($setup['reservation'], 1);
    $setup['reservation']->booker->update(['nationality_code' => null]);
    $staff = bsSummary($setup, forPrint: true);
    $guest = app(BookingSummary::class)->for($setup['property']->fresh(), $setup['reservation']->fresh(), forPrint: true, withNotes: false);

    expect($staff->taxNotes)->not->toBe([])
        ->and($guest->taxNotes)->toBe([])
        ->and($guest->bankAccounts)->toBe([])
        ->and($guest->totals)->toEqual($staff->totals)
        ->and($guest->lines)->toEqual($staff->lines);
});

test('posted and scheduled nights share one row with their tax, and the totals match the print without tax columns', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], checkedIn: true);
    $folio = app(CreateFolio::class)($setup['reservation'], $unit);
    bsPostNight($unit);
    bsPay($folio, '50.00');
    $plain = bsSummary($setup, forPrint: true);
    $summary = bsTaxColumns($setup);
    $row = $summary->lines->groups[0]->rows[0];

    expect([$row->tax->quantity, $row->tax->unitPrice(), $row->tax->net, $row->tax->rate, $row->tax->amount])->toBe([3, '100.00', '300.00', '8%', '24.00'])
        ->and($summary->lines->groups[0]->rows)->toHaveCount(1)
        ->and($summary->lines->total)->toBe($plain->lines->total)
        ->and([$summary->totals->gross, $summary->totals->total, $summary->totals->payment, $summary->totals->balance])->toBe(['300.00', $plain->lines->total, $summary->paid, $plain->balanceDue]);
});

test('a tax for foreign guests prints its amount, 0.00 or no row by the nationality', function (?string $nationality, array $taxes) {
    $setup = bsSetup();
    bsForeignTax($setup);
    bsUnit($setup['reservation'], 1);
    $setup['reservation']->booker->update(['nationality_code' => $nationality]);
    $names = $setup['property']->taxes()->orderBy('id')->pluck('name')->all();

    expect(bsTotalTaxes(bsTaxColumns($setup)))->toBe(array_map(fn (string $amount, int $index): array => [$names[$index], $amount], $taxes, array_keys($taxes)));
})->with([
    'foreign' => ['DE', ['8.00', '10.00']],
    'Malaysian' => ['MY', ['8.00', '0.00']],
    'missing' => [null, ['8.00']],
]);

test('a package sold per guest prints its guests as the quantity, unless a child stays too', function (int $children, array $expected) {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 3, '1000.00');
    $unit->forceFill(['adults' => 2, 'children' => $children])->save();
    $unit->ratePlan->forceFill(['pricing_basis' => PricingBasis::Package, 'fixed_nights' => 3, 'package_unit' => PackageUnit::PerGuest])->save();
    $tax = bsTaxColumns($setup)->lines->groups[0]->rows[0]->tax;

    expect([$tax->quantity, $tax->unitPrice(), $tax->net])->toBe($expected);
})->with([
    'adults only' => [0, [2, '1500.00', '3000.00']],
    'with a child' => [1, [3, '1000.00', '3000.00']],
]);

test('an add-on prints its quantity in its own column', function () {
    $setup = bsSetup();
    $unit = bsUnit($setup['reservation'], 1);
    UnitAddOn::factory()->create(['reservation_unit_id' => $unit->id, 'quantity' => 2, 'unit_amount' => '80.00', 'folio_line_id' => null]);
    $row = collect(bsTaxColumns($setup)->lines->groups[0]->rows)->last();

    expect($row->text())->not->toContain('×')
        ->and([$row->tax->quantity, $row->tax->unitPrice(), $row->tax->net])->toBe([2, '80.00', '160.00']);
});

test('the print shows the tax columns and one totals block, and lists the payments without repeating the balance', function () {
    $setup = bsSetup();
    Tax::query()->where('property_id', $setup['property']->id)->update(['code' => 'SST']);
    $unit = bsUnit($setup['reservation']);
    bsPay(app(CreateFolio::class)($setup['reservation'], $unit), '50.00');
    $setup['property']->bookingSummarySetting->update(['show_amount_in_words' => true]);
    $html = view('pdf.booking-summary', ['summary' => bsTaxColumns($setup), 'print' => app(PrintProfile::class)->for($setup['property']->fresh())])->render();

    expect($html)->toContain('Total excl. SST', 'Tax rate', 'Total incl. SST', 'Gross (MYR)', 'Service tax 8% (MYR)', 'Total amount (MYR)', 'Payment (MYR)', 'R-1002')
        ->and(substr_count($html, 'Balance due'))->toBe(1)
        ->and(substr_count($html, 'Ringgit Malaysia'))->toBe(1);

    $this->actingAs($setup['user'])->get(route('reservations.booking-summary', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('a long amount in words breaks into even lines and a short one stays whole', function () {
    expect(DocumentText::balanced('Ringgit Malaysia two thousand seven hundred and ninety and eighty sen only', 63))
        ->toBe(['Ringgit Malaysia two thousand seven', 'hundred and ninety and eighty sen only'])
        ->and(DocumentText::balanced('Ringgit Malaysia two thousand and four only', 63))->toBe(['Ringgit Malaysia two thousand and four only']);
});

test('the Excel holds the tax columns and the totals block of the PDF', function () {
    $setup = bsSetup();
    Tax::query()->where('property_id', $setup['property']->id)->update(['code' => 'SST']);
    $unit = bsUnit($setup['reservation']);
    bsPay(app(CreateFolio::class)($setup['reservation'], $unit), '50.00');
    $summary = bsTaxColumns($setup);
    $rows = bsExcelRows($this->actingAs($setup['user'])->get(route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))->assertOk());
    $cells = array_map(fn (array $row): array => array_values(array_filter($row, fn ($cell): bool => $cell !== '' && $cell !== null)), $rows);
    $line = collect($cells)->first(fn (array $row): bool => in_array('8%', $row, true));
    $amount = fn (string $label): float => (float) collect($cells)->first(fn (array $row): bool => ($row[0] ?? null) === $label)[1];

    expect(collect($cells)->contains(fn (array $row): bool => array_slice($row, -6) === ['Qty', 'Unit price', 'Total excl. SST', 'Tax rate', 'SST', 'Total incl. SST']))->toBeTrue()
        ->and(array_map(fn ($cell) => is_numeric($cell) ? (float) $cell : $cell, array_slice($line, -6)))->toBe([3.0, 100.0, 300.0, '8%', 24.0, 324.0])
        ->and([$amount('Gross MYR'), $amount('Service tax 8% MYR'), $amount('Total amount MYR'), $amount('Payment MYR'), $amount('Balance due MYR')])->toBe([300.0, 24.0, 324.0, 50.0, (float) $summary->balanceDue])
        ->and(collect($cells)->filter(fn (array $row): bool => ($row[0] ?? null) === 'Balance due MYR'))->toHaveCount(1);
});

test('a rounding prints above the total on the PDF and the Excel, and gross and tax stay', function () {
    $setup = bsSetup();
    TransactionCode::factory()->system(SystemTransactionCode::Rounding)->create(['property_id' => $setup['property']->id]);
    $folio = app(CreateFolio::class)($setup['reservation'], bsUnit($setup['reservation'], 1, '3510.19'));
    bsPay($folio, '3791.00');
    $html = fn (): string => view('pdf.booking-summary', ['summary' => bsSummary($setup, forPrint: true), 'print' => app(PrintProfile::class)->for($setup['property']->fresh())])->render();

    expect(bsSummary($setup, forPrint: true)->balanceDue)->toBe('0.01')
        ->and($html())->not->toContain('Rounding');

    app(PostRounding::class)($setup['user'], $folio, '-0.01');
    $summary = bsSummary($setup, forPrint: true);

    expect([$summary->totals->gross, $summary->totals->taxes[0]->amount, $summary->totals->rounding, $summary->totals->total, $summary->totals->payment, $summary->balanceDue])
        ->toBe(['3510.19', '280.82', '-0.01', '3791.00', '3791.00', '0.00'])
        ->and(collect($summary->lines->groups)->flatMap(fn ($group) => $group->rows))->toHaveCount(1)
        ->and(preg_match('/Rounding \(MYR\).*-0\.01.*Total amount \(MYR\).*3,791\.00/s', $html()))->toBe(1);

    $rows = bsExcelRows($this->actingAs($setup['user'])->get(route('reservations.booking-summary.excel', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]))->assertOk());
    $amounts = collect($rows)->map(fn (array $row): array => array_values(array_filter($row, fn ($cell): bool => $cell !== '' && $cell !== null)))->filter(fn (array $row): bool => count($row) === 2)->mapWithKeys(fn (array $row): array => [(string) $row[0] => $row[1]]);

    expect([(float) $amounts['Rounding MYR'], (float) $amounts['Total amount MYR'], (float) $amounts['Balance due MYR']])->toBe([-0.01, 3791.0, 0.0]);
});
