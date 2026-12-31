<?php

use App\Actions\CityLedger\AllocateArPayment;
use App\Actions\CityLedger\ReverseAllocation;
use App\Data\Reports\ReportFilters;
use App\Enums\PaymentMethodType;
use App\Models\ArPayment;
use App\Models\BusinessDate;
use App\Models\NightAudit;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Services\NightAudit\AuditResultSummary;
use App\Services\Reports\PaymentsReport;

require_once __DIR__.'/../Support/AgentTripSetup.php';

/**
 * The [receipt, amount] rows of the Payments report of a lodge over October 2026.
 *
 * @return list<array{0: string, 1: string}>
 */
function tripReportRows(Property $lodge, ?int $staff = null): array
{
    $rows = app(PaymentsReport::class)->rows($lodge, new ReportFilters(from: '2026-10-01', to: '2026-10-31', staff: $staff));

    return array_map(fn ($row): array => [$row->receipt, $row->amount], $rows);
}

/**
 * The [method, count, amount] payments in the night audit summary of a lodge for the day a payment was received.
 *
 * @return list<array{0: string, 1: int, 2: string}>
 */
function tripAuditPayments(Property $lodge, ArPayment $payment): array
{
    $date = BusinessDate::query()->where('property_id', $lodge->id)->whereDate('date', $payment->received_on)->first()
        ?? BusinessDate::factory()->create(['property_id' => $lodge->id, 'date' => $payment->received_on]);
    $audit = NightAudit::factory()->create(['property_id' => $lodge->id, 'business_date_id' => $date->id]);

    return array_map(fn (array $row): array => [$row['name'], $row['count'], (string) $row['amount']->getAmount()], app(AuditResultSummary::class)->forAudit($audit)->payments);
}

test('each lodge reports its own share of an agent payment, and the credit stays at the trip lodge', function () {
    $trip = shareSetup();
    ['sepilok' => $sepilok, 'kinabatangan' => $kinabatangan] = $trip['setup'];

    $payment = sharePay($trip, '1000.00');

    expect(tripReportRows($sepilok))->toBe([[$payment->receipt_number, '500.00']])
        ->and(tripReportRows($kinabatangan))->toBe([[$payment->receipt_number, '500.00']])
        ->and(tripAuditPayments($sepilok, $payment))->toBe([[$trip['method']->name, 1, '500.00']])
        ->and(tripAuditPayments($kinabatangan, $payment))->toBe([[$trip['method']->name, 1, '500.00']]);
});

test('a payment that is all for the other lodge shows only there', function () {
    $trip = shareSetup('0.00', '500.00');

    $payment = sharePay($trip, '500.00');

    expect(tripReportRows($trip['setup']['sepilok']))->toBe([])
        ->and(tripReportRows($trip['setup']['kinabatangan']))->toBe([[$payment->receipt_number, '500.00']])
        ->and(tripAuditPayments($trip['setup']['sepilok'], $payment))->toBe([]);
});

test('reversing the match gives the whole payment back to the trip lodge', function () {
    $trip = shareSetup();
    $payment = sharePay($trip, '800.00');

    app(ReverseAllocation::class)($trip['setup']['manager'], $payment->allocations()->sole(), 'Wrong invoice');

    expect(tripReportRows($trip['setup']['sepilok']))->toBe([[$payment->receipt_number, '800.00']])
        ->and(tripReportRows($trip['setup']['kinabatangan']))->toBe([])
        ->and(tripAuditPayments($trip['setup']['kinabatangan'], $payment))->toBe([]);
});

test('a lodge outside the trip sees nothing, and the staff filter keeps the share of its receiver', function () {
    $trip = shareSetup();
    $payment = sharePay($trip, '800.00');
    $kinabatangan = $trip['setup']['kinabatangan'];

    expect(tripReportRows(Property::factory()->live()->create()))->toBe([])
        ->and(tripReportRows($kinabatangan, $payment->received_by))->toBe([[$payment->receipt_number, '500.00']])
        ->and(tripReportRows($kinabatangan, $payment->received_by + 1000))->toBe([]);
});

test('credit from the old system is in no report, matched to a trip invoice or not', function (bool $match) {
    $trip = shareSetup();
    ['sepilok' => $sepilok, 'kinabatangan' => $kinabatangan, 'manager' => $manager] = $trip['setup'];
    $method = PaymentMethod::factory()->create(['property_id' => $sepilok->id, 'type' => PaymentMethodType::OldSystem]);
    $credit = ArPayment::factory()->create(['property_id' => $sepilok->id, 'company_id' => $trip['agent']->id, 'payment_method_id' => $method->id, 'amount' => '800.00', 'receipt_number' => null, 'reference' => 'OR-2026-0345', 'received_on' => '2026-10-14']);

    if ($match) {
        app(AllocateArPayment::class)($manager, $credit, [$trip['invoice']->id => '800.00']);
    }

    foreach ([$sepilok, $kinabatangan] as $lodge) {
        expect(tripReportRows($lodge))->toBe([])
            ->and(tripAuditPayments($lodge, $credit))->toBe([]);
    }
})->with(['not matched' => false, 'matched' => true]);

test('an export of selected rows at the other lodge has only its own share', function () {
    $trip = shareSetup();
    $payment = sharePay($trip, '800.00');
    $not = sharePay($trip, '50.00');
    $filters = new ReportFilters(from: '2026-10-01', to: '2026-10-31');

    $rows = app(PaymentsReport::class)->rows($trip['setup']['kinabatangan'], $filters, ["ar:{$payment->id}", "ar:{$not->id}"]);

    expect(array_map(fn ($row): array => [$row->key, $row->amount], $rows))->toBe([["ar:{$payment->id}", '500.00']]);
});
