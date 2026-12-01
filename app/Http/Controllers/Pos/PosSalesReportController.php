<?php

namespace App\Http\Controllers\Pos;

use App\Data\Property\CurrencyData;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Services\Pos\PosCsvExport;
use App\Services\Pos\PosSalesReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Walk-in and room-charged POS sales for a date range: outlet, category, item/COGS margin, payment mix, hourly peak,
 * staff performance, RMCD SST summary, audit, included meals, and staff time-clock records, plus CSV exports.
 */
class PosSalesReportController extends Controller
{
    public function __invoke(Request $request, Property $property, PosSalesReport $report): Response
    {
        $property->loadMissing('settings');
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'tab' => ['nullable', Rule::in(['overview', 'items', 'payments', 'hourly'])],
        ]);
        $from = $filters['from'] ?? now()->startOfMonth()->toDateString();
        $to = $filters['to'] ?? now()->toDateString();

        return Inertia::render('reports/pos-sales', [
            'currency' => CurrencyData::forProperty($property),
            'filters' => ['from' => $from, 'to' => $to],
            'tab' => $filters['tab'] ?? 'overview',
            ...$report->forRange($property, $from, $to),
        ]);
    }

    public function export(Request $request, Property $property, PosSalesReport $report, PosCsvExport $csv): StreamedResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'section' => ['nullable', Rule::in(['summary', 'items', 'payments', 'hourly', 'staff', 'taxes'])],
        ]);
        $from = $validated['from'] ?? now()->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now()->toDateString();
        $section = $validated['section'] ?? 'summary';
        $data = $report->forRange($property, $from, $to);
        $prefix = "pos-sales-{$section}-{$from}-to-{$to}.csv";

        return match ($section) {
            'items' => $csv->download(
                $prefix,
                ['Item', 'Variant', 'Category', 'Quantity', 'Gross', 'Net', 'COGS', 'Gross Margin', 'Margin %'],
                array_map(fn (array $row): array => [
                    $row['itemName'],
                    $row['variantName'],
                    $row['categoryName'],
                    $row['quantity'],
                    $row['gross'],
                    $row['net'],
                    $row['cogs'],
                    $row['margin'],
                    $row['marginPercent'] ?? '',
                ], $data['byItem']),
            ),
            'payments' => $csv->download(
                $prefix,
                ['Payment Method', 'Tender Type', 'Transactions', 'Total', 'Pending Verification Count', 'Pending Verification Amount'],
                array_map(fn (array $row): array => [
                    $row['name'],
                    $row['tenderLabel'],
                    $row['count'],
                    $row['total'],
                    $row['pendingCount'],
                    $row['pendingTotal'],
                ], $data['byPaymentMethod']),
            ),
            'hourly' => $csv->download(
                $prefix,
                ['Hour', 'Orders', 'Covers', 'Sales Total'],
                array_map(fn (array $row): array => [
                    $row['label'],
                    $row['orders'],
                    $row['covers'],
                    $row['total'],
                ], $data['byHour']),
            ),
            'staff' => $csv->download(
                $prefix,
                ['Staff', 'Settled Orders', 'Total Sales', 'Average Order', 'Discounts', 'Tips / Gratuity', 'Voided Orders'],
                array_map(fn (array $row): array => [
                    $row['staffName'],
                    $row['orders'],
                    $row['total'],
                    $row['averageOrder'] ?? '',
                    $row['discounts'],
                    $row['tips'],
                    $row['voidedOrders'],
                ], $data['byStaff']),
            ),
            'taxes' => $csv->download(
                $prefix,
                ['Outlet', 'Tax Code', 'Tax Name', 'Rate %', 'LHDN Tax Type', 'Inclusive', 'Taxable Base', 'Tax Amount'],
                array_map(fn (array $row): array => [
                    $row['outletName'],
                    $row['taxCode'],
                    $row['taxName'],
                    $row['taxRate'],
                    $row['lhdnTaxType'] ?? '',
                    $row['isInclusive'] ? 'Yes' : 'No',
                    $row['taxableBase'],
                    $row['taxAmount'],
                ], $data['byTax']),
            ),
            default => $csv->download(
                $prefix,
                ['Business Date', 'Orders', 'Total Sales'],
                array_map(fn (array $row): array => [
                    $row['date'],
                    $row['orders'],
                    $row['total'],
                ], $data['daily']),
            ),
        };
    }
}
