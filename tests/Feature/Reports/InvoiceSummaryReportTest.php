<?php

require_once __DIR__.'/../Support/ReportSetup.php';
require_once __DIR__.'/../Support/TripSetup.php';

use App\Actions\Folio\CloseFolio;
use App\Actions\Packages\IssueTripInvoice;
use App\Enums\DefaultRoleEnum;
use App\Enums\FolioStatus;
use App\Enums\SystemTransactionCode;
use App\Enums\TransactionKind;
use App\Models\Company;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Property;
use App\Models\TransactionCode;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function invoiceUrl(Property $property, string $query = '?from=2026-10-01&to=2026-10-14'): string
{
    return "/p/{$property->code}/reports/invoice-summary".$query;
}

function invoiceFolio(Property $property, string $number, array $attributes = []): Folio
{
    return Folio::factory()->closed()->create(['property_id' => $property->id, 'invoice_number' => $number, ...$attributes]);
}

function invoiceLine(Folio $folio, TransactionCode $code, string $amount): FolioLine
{
    return FolioLine::factory()->create([
        'folio_id' => $folio->id,
        'transaction_code_id' => $code->id,
        'kind' => $code->kind,
        'description' => $code->name,
        'amount' => $amount,
        'unit_amount' => $amount,
        'posting_date' => '2026-10-10',
    ]);
}

/**
 * @return array{room: TransactionCode, tax: TransactionCode, discount: TransactionCode, cash: TransactionCode, directBill: TransactionCode}
 */
function invoiceCodes(Property $property): array
{
    return [
        'room' => TransactionCode::factory()->for($property)->create(['code' => 'ROOM']),
        'tax' => TransactionCode::factory()->for($property)->create(['code' => 'SST', 'kind' => TransactionKind::Tax]),
        'discount' => TransactionCode::factory()->for($property)->create(['code' => 'DISC', 'kind' => TransactionKind::Adjustment]),
        'cash' => TransactionCode::factory()->for($property)->create(['code' => 'CASH', 'kind' => TransactionKind::Payment]),
        'directBill' => TransactionCode::factory()->for($property)->system(SystemTransactionCode::DirectBillPayment)->create(),
    ];
}

test('the page needs reports.view and is scoped to the property', function () {
    [$front, $frontProperty] = reportSetup(DefaultRoleEnum::FrontDesk);
    [$manager, $own] = reportSetup();
    [, $other] = reportSetup();
    invoiceFolio($own, 'INV-1');
    invoiceFolio($other, 'INV-2');

    $this->actingAs($front)->get(invoiceUrl($frontProperty))->assertForbidden();
    $this->actingAs($manager)->get(invoiceUrl($other))->assertNotFound();
    $this->actingAs($manager)->get(invoiceUrl($own))->assertInertia(fn (Assert $page) => $page
        ->component('reports/invoice-summary')
        ->where('maxRangeDays', 366)
        ->where('sort', 'date')
        ->where('search', '')
        ->has('layout.columns', 13)
        ->where('rows.meta.total', 1)
        ->where('rows.data.0.invoice', 'INV-1'));
});

test('a folio invoice shows its charges, tax, payments, city ledger and balance', function () {
    [$user, $property] = reportSetup();
    $codes = invoiceCodes($property);
    $company = Company::factory()->create(['property_id' => $property->id, 'name' => 'Borneo Tours']);
    $folio = invoiceFolio($property, 'INV-1001', ['payer_company_id' => $company->id]);
    invoiceLine($folio, $codes['room'], '200.00');
    invoiceLine($folio, $codes['discount'], '-10.00');
    invoiceLine($folio, $codes['tax'], '20.00');
    invoiceLine($folio, $codes['cash'], '-100.00');
    invoiceLine($folio, $codes['directBill'], '-50.00');

    $this->actingAs($user)->get(invoiceUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 1)
        ->where('rows.data.0', fn ($row) => $row['key'] === "folio:{$folio->id}"
            && $row['date'] === '2026-10-14'
            && $row['kind'] === 'Folio'
            && $row['folio'] === $folio->number
            && $row['billTo'] === 'Borneo Tours'
            && $row['staff'] === $folio->closer->name
            && [$row['charges'], $row['tax'], $row['total'], $row['paid'], $row['cityLedger'], $row['balance']] === ['190.00', '20.00', '210.00', '100.00', '50.00', '60.00'])
        ->where('totals.figures.total', '210.00')
        ->where('totals.figures.balance', '60.00'));
});

test('only invoices still issued in the dates are listed', function () {
    [$user, $property] = reportSetup();
    invoiceFolio($property, 'INV-IN');
    invoiceFolio($property, 'INV-OLD', ['closed_at' => '2026-09-20 04:00:00']);
    Folio::factory()->closed()->create(['property_id' => $property->id, 'invoice_number' => null]);
    Folio::factory()->create(['property_id' => $property->id, 'invoice_number' => 'INV-REOPENED']);
    Folio::factory()->voided()->create(['property_id' => $property->id, 'invoice_number' => 'INV-VOID', 'closed_at' => now()]);

    $this->actingAs($user)->get(invoiceUrl($property))->assertInertia(fn (Assert $page) => $page
        ->where('rows.data', fn ($rows) => collect($rows)->pluck('invoice')->all() === ['INV-IN']));
});

test('the date is the closing day in the property time zone', function () {
    [$user, $property] = reportSetup(settings: ['time_zone' => 'Asia/Kuala_Lumpur']);
    invoiceFolio($property, 'INV-LATE', ['closed_at' => '2026-10-12 17:30:00']);

    $this->actingAs($user)->get(invoiceUrl($property, '?from=2026-10-13&to=2026-10-13'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 1)
        ->where('rows.data.0.date', '2026-10-13'));
    $this->actingAs($user)->get(invoiceUrl($property, '?from=2026-10-12&to=2026-10-12'))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 0));
});

test('the search keeps the matching invoices and narrows the totals', function () {
    [$user, $property] = reportSetup();
    $codes = invoiceCodes($property);
    invoiceLine(invoiceFolio($property, 'INV-4242'), $codes['room'], '300.00');
    invoiceLine(invoiceFolio($property, 'INV-1111'), $codes['room'], '500.00');

    $this->actingAs($user)->get(invoiceUrl($property, '?from=2026-10-01&to=2026-10-14&search=inv-42'))->assertInertia(fn (Assert $page) => $page
        ->where('search', 'inv-42')
        ->where('rows.meta.total', 1)
        ->where('totals.figures.total', '300.00'));
});

test('a trip invoice is one row at the trip lodge that adds up the folios of every stay', function () {
    $setup = tripSetup();
    $result = bookTrip($setup, tripData($setup));
    $lead = $result->lead->fresh();
    $leadFolio = Folio::factory()->master()->create(['property_id' => $setup['sepilok']->id, 'reservation_id' => $lead->id]);
    $otherFolio = Folio::factory()->master()->create(['property_id' => $setup['kinabatangan']->id, 'reservation_id' => $result->stays[0]->id]);
    foreach ([[$leadFolio, $setup['sepilok'], '300.00'], [$otherFolio, $setup['kinabatangan'], '450.00']] as [$folio, $lodge, $amount]) {
        invoiceLine($folio, TransactionCode::factory()->for($lodge)->create(), $amount);
        invoiceLine($folio, TransactionCode::factory()->for($lodge)->create(['kind' => TransactionKind::Payment]), "-{$amount}");
        expect(app(CloseFolio::class)($setup['manager'], $folio)->isRefused())->toBeFalse();
    }
    expect(app(IssueTripInvoice::class)($setup['manager'], $setup['sepilok'], $lead)->refusal)->toBeNull();
    $trip = Trip::query()->sole();

    $this->actingAs($setup['manager'])->get(invoiceUrl($setup['sepilok']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 1)
        ->where('rows.data.0', fn ($row) => $row['key'] === "trip:{$trip->id}"
            && $row['invoice'] === $trip->invoice_number
            && $row['kind'] === 'Trip'
            && $row['folio'] === "{$leadFolio->number}, {$otherFolio->number}"
            && $row['reservation'] === $lead->reference
            && $row['staff'] === $setup['manager']->name
            && [$row['total'], $row['paid'], $row['balance']] === ['750.00', '750.00', '0.00']));
    $this->actingAs($setup['manager'])->get(invoiceUrl($setup['kinabatangan']))->assertInertia(fn (Assert $page) => $page
        ->where('rows.meta.total', 0));
    expect($leadFolio->fresh()->status)->toBe(FolioStatus::Closed)
        ->and($leadFolio->fresh()->invoice_number)->toBeNull();
});

test('the CSV keeps only the selected invoices', function () {
    [$user, $property] = reportSetup();
    $codes = invoiceCodes($property);
    $first = invoiceFolio($property, 'INV-1');
    invoiceLine($first, $codes['room'], '100.00');
    invoiceLine(invoiceFolio($property, 'INV-2'), $codes['room'], '900.00');

    $response = $this->actingAs($user)->post("/p/{$property->code}/reports/invoice-summary/spreadsheet", [
        'from' => '2026-10-01', 'to' => '2026-10-14', 'format' => 'csv', 'rowKeys' => ["folio:{$first->id}"],
    ]);
    $rows = array_map('str_getcsv', array_values(array_filter(explode("\n", ltrim($response->streamedContent(), "\xEF\xBB\xBF")))));

    expect($rows)->toHaveCount(3)
        ->and($rows[1][0])->toBe('INV-1');
});

test('more invoices add no queries', function () {
    [$user, $property] = reportSetup();
    $codes = invoiceCodes($property);
    $make = function () use ($property, $codes): void {
        $company = Company::factory()->create(['property_id' => $property->id]);
        $folio = invoiceFolio($property, 'INV-'.fake()->unique()->numerify('#####'), ['payer_company_id' => $company->id]);
        invoiceLine($folio, $codes['room'], '100.00');
        invoiceLine($folio, $codes['cash'], '-40.00');
    };
    $make();
    $this->actingAs($user)->get(invoiceUrl($property));

    DB::enableQueryLog();
    $this->get(invoiceUrl($property));
    $count = count(DB::getQueryLog());

    foreach (range(1, 5) as $ignored) {
        $make();
    }

    DB::flushQueryLog();
    $this->get(invoiceUrl($property))->assertInertia(fn (Assert $page) => $page->where('rows.meta.total', 6));

    expect(count(DB::getQueryLog()))->toBe($count);
});
