<?php

namespace App\Services\Pos;

use App\Enums\PosOrderStatus;
use App\Enums\PosPaymentDirection;
use App\Enums\PosPaymentStatus;
use App\Enums\PosReconciliationStatus;
use App\Enums\PosTenderType;
use App\Models\PosTimeClock;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Read-only sales, item/COGS margin, payment mix, hourly peak, staff performance, RMCD SST/tax summary, audit,
 * included-meal redemption, and staff time-clock aggregates for the POS Sales report.
 */
class PosSalesReport
{
    /**
     * @return array{
     *     summary: array{total: string, orders: int, averageOrder: ?string, discounts: string},
     *     daily: list<array{date: string, total: string, orders: int}>,
     *     byOutlet: list<array{name: string, total: string, orders: int, discounts: string}>,
     *     byCategory: list<array{name: string, net: string, quantity: string}>,
     *     byItem: list<array{itemName: string, variantName: string, categoryName: string, quantity: string, gross: string, net: string, cogs: string, margin: string, marginPercent: ?string}>,
     *     cogsSummary: array{netRevenue: string, totalCogs: string, grossProfit: string, marginPercent: ?string, costedLinePercent: int},
     *     byPaymentMethod: list<array{name: string, tenderType: string, tenderLabel: string, count: int, total: string, pendingCount: int, pendingTotal: string}>,
     *     pendingPayments: list<array{id: int, orderId: int, orderNumber: ?string, outletName: string, businessDate: ?string, tenderLabel: string, amount: string, reference: ?string, paidAt: string}>,
     *     byHour: list<array{hour: int, label: string, orders: int, covers: int, total: string}>,
     *     byStaff: list<array{staffName: string, orders: int, total: string, averageOrder: ?string, discounts: string, tips: string, voidedOrders: int}>,
     *     tipSummary: array{totalTips: string, tippedOrders: int},
     *     byTax: list<array{outletName: string, taxCode: string, taxName: string, taxRate: string, lhdnTaxType: ?string, isInclusive: bool, taxableBase: string, taxAmount: string}>,
     *     audit: array{voidedOrders: int, voidedLines: int, refunds: int},
     *     redeemedMeals: list<array{outletName: string, mealPeriodName: string, portions: string, grossValue: string}>,
     *     timeClocks: list<array{id: int, staffName: string, outletName: string, clockedInAt: string, clockedOutAt: ?string, minutes: ?int}>
     * }
     */
    public function forRange(Property $property, string $from, string $to): array
    {
        $property->loadMissing('settings');

        $orders = fn () => DB::table('pos_orders')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to]);

        $byOutlet = $orders()
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->join('pos_outlets', 'pos_outlets.id', '=', 'pos_orders.pos_outlet_id')
            ->selectRaw("pos_outlets.name as name, sum(case when order_type = 'sale' then grand_total else -grand_total end) as total, sum(case when order_type = 'sale' then 1 else 0 end) as orders, sum(case when order_type = 'sale' then discount_total else -discount_total end) as discounts")
            ->groupBy('pos_outlets.name')
            ->orderBy('pos_outlets.name')
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'total' => number_format((float) $row->total, 2, '.', ''),
                'orders' => (int) $row->orders,
                'discounts' => number_format((float) $row->discounts, 2, '.', ''),
            ])
            ->all();

        $byCategory = DB::table('pos_order_lines')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->join('pos_item_variants', 'pos_item_variants.id', '=', 'pos_order_lines.pos_item_variant_id')
            ->join('pos_items', 'pos_items.id', '=', 'pos_item_variants.pos_item_id')
            ->join('pos_categories', 'pos_categories.id', '=', 'pos_items.pos_category_id')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_lines.kitchen_status', '<>', 'voided')
            ->selectRaw("pos_categories.name as name, sum(case when pos_orders.order_type = 'sale' then pos_order_lines.net_amount else -pos_order_lines.net_amount end) as net, sum(case when pos_orders.order_type = 'sale' then pos_order_lines.quantity else -pos_order_lines.quantity end) as quantity")
            ->groupBy('pos_categories.name')
            ->orderByDesc('net')
            ->get()
            ->map(fn (object $row): array => [
                'name' => (string) $row->name,
                'net' => number_format((float) $row->net, 2, '.', ''),
                'quantity' => (string) (float) $row->quantity,
            ])
            ->all();

        [$byItem, $cogsSummary] = $this->itemsAndCogs($property, $from, $to);
        $byPaymentMethod = $this->paymentMethods($property, $from, $to);
        $pendingPayments = $this->pendingPayments($property, $from, $to);
        $byHour = $this->hourly($property, $from, $to);
        $byStaff = $this->staff($property, $from, $to);
        $byTax = $this->taxes($property, $from, $to);

        $voidedLines = DB::table('pos_order_lines')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->where('pos_orders.property_id', $property->id)
            ->whereRaw('coalesce(pos_orders.business_date, date(pos_orders.opened_at)) between ? and ?', [$from, $to])
            ->where('pos_order_lines.kitchen_status', 'voided')
            ->count();

        $redeemedMeals = DB::table('pos_order_lines')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->join('pos_outlets', 'pos_outlets.id', '=', 'pos_orders.pos_outlet_id')
            ->leftJoin('pos_item_variants', 'pos_item_variants.id', '=', 'pos_order_lines.pos_item_variant_id')
            ->leftJoin('pos_items', 'pos_items.id', '=', 'pos_item_variants.pos_item_id')
            ->leftJoin('meal_periods', 'meal_periods.id', '=', 'pos_items.meal_period_id')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_lines.kitchen_status', '<>', 'voided')
            ->where('pos_order_lines.is_entitlement_covered', true)
            ->selectRaw("pos_outlets.name as outlet_name, coalesce(meal_periods.name, 'Included meal') as meal_period_name, sum(case when pos_orders.order_type = 'sale' then pos_order_lines.quantity else -pos_order_lines.quantity end) as portions, sum(case when pos_orders.order_type = 'sale' then pos_order_lines.line_gross else -pos_order_lines.line_gross end) as gross_value")
            ->groupBy('pos_outlets.name', 'meal_periods.name')
            ->orderBy('pos_outlets.name')
            ->get()
            ->map(fn (object $row): array => [
                'outletName' => (string) $row->outlet_name,
                'mealPeriodName' => (string) $row->meal_period_name,
                'portions' => (string) (float) $row->portions,
                'grossValue' => number_format((float) $row->gross_value, 2, '.', ''),
            ])
            ->all();

        $timeClocks = PosTimeClock::query()
            ->where('property_id', $property->id)
            ->whereDate('clocked_in_at', '>=', $from)
            ->whereDate('clocked_in_at', '<=', $to)
            ->with(['user:id,name', 'outlet:id,name'])
            ->orderByDesc('clocked_in_at')
            ->limit(100)
            ->get()
            ->map(fn (PosTimeClock $row): array => [
                'id' => $row->id,
                'staffName' => $row->user->name,
                'outletName' => $row->outlet->name,
                'clockedInAt' => $row->clocked_in_at->toIso8601String(),
                'clockedOutAt' => $row->clocked_out_at?->toIso8601String(),
                'minutes' => $row->clocked_out_at === null ? null : (int) $row->clocked_in_at->diffInMinutes($row->clocked_out_at),
            ])
            ->values()
            ->all();

        return [
            'summary' => $this->summary($byOutlet),
            'daily' => $this->daily($orders(), $from, $to),
            'byOutlet' => array_values($byOutlet),
            'byCategory' => array_values($byCategory),
            'byItem' => $byItem,
            'cogsSummary' => $cogsSummary,
            'byPaymentMethod' => $byPaymentMethod,
            'pendingPayments' => $pendingPayments,
            'byHour' => $byHour,
            'byStaff' => $byStaff,
            'tipSummary' => $this->tipSummary($orders()),
            'byTax' => $byTax,
            'audit' => [
                'voidedOrders' => $orders()->where('pos_orders.status', PosOrderStatus::Voided->value)->count(),
                'voidedLines' => $voidedLines,
                'refunds' => $orders()->where('pos_orders.order_type', 'refund')->count(),
            ],
            'redeemedMeals' => array_values($redeemedMeals),
            'timeClocks' => array_values($timeClocks),
        ];
    }

    /**
     * Per-item sales volume, net revenue, recipe COGS, and gross margin.
     *
     * @return array{
     *     0: list<array{itemName: string, variantName: string, categoryName: string, quantity: string, gross: string, net: string, cogs: string, margin: string, marginPercent: ?string}>,
     *     1: array{netRevenue: string, totalCogs: string, grossProfit: string, marginPercent: ?string, costedLinePercent: int}
     * }
     */
    private function itemsAndCogs(Property $property, string $from, string $to): array
    {
        $rows = DB::table('pos_order_lines')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->leftJoin('pos_item_variants', 'pos_item_variants.id', '=', 'pos_order_lines.pos_item_variant_id')
            ->leftJoin('pos_items', 'pos_items.id', '=', 'pos_item_variants.pos_item_id')
            ->leftJoin('pos_categories', 'pos_categories.id', '=', 'pos_items.pos_category_id')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_lines.kitchen_status', '<>', 'voided')
            ->selectRaw("
                pos_order_lines.item_name as item_name,
                pos_order_lines.variant_name as variant_name,
                coalesce(pos_categories.name, 'Other') as category_name,
                sum(case when pos_orders.order_type = 'sale' then pos_order_lines.quantity else -pos_order_lines.quantity end) as quantity,
                sum(case when pos_orders.order_type = 'sale' then pos_order_lines.line_gross else -pos_order_lines.line_gross end) as gross,
                sum(case when pos_orders.order_type = 'sale' then pos_order_lines.net_amount else -pos_order_lines.net_amount end) as net,
                sum(case when pos_orders.order_type = 'sale' then coalesce(pos_order_lines.unit_cost, 0) * pos_order_lines.quantity else -(coalesce(pos_order_lines.unit_cost, 0) * pos_order_lines.quantity) end) as cogs,
                count(*) as line_count,
                sum(case when pos_order_lines.unit_cost is not null and pos_order_lines.unit_cost > 0 then 1 else 0 end) as costed_lines
            ")
            ->groupBy('pos_order_lines.item_name', 'pos_order_lines.variant_name', 'pos_categories.name')
            ->orderByDesc('net')
            ->get();

        $netTotal = BigDecimal::zero()->toScale(2);
        $cogsTotal = BigDecimal::zero()->toScale(2);
        $lineTotal = 0;
        $costedTotal = 0;
        $items = [];

        foreach ($rows as $row) {
            $net = BigDecimal::of(number_format((float) $row->net, 2, '.', ''));
            $cogs = BigDecimal::of(number_format((float) $row->cogs, 2, '.', ''));
            $margin = $net->minus($cogs)->toScale(2, RoundingMode::HalfUp);
            $marginPercent = $net->isPositive()
                ? (string) $margin->multipliedBy(100)->dividedBy($net, 1, RoundingMode::HalfUp)
                : null;

            $netTotal = $netTotal->plus($net);
            $cogsTotal = $cogsTotal->plus($cogs);
            $lineTotal += (int) $row->line_count;
            $costedTotal += (int) $row->costed_lines;

            $items[] = [
                'itemName' => (string) $row->item_name,
                'variantName' => (string) $row->variant_name,
                'categoryName' => (string) $row->category_name,
                'quantity' => (string) (float) $row->quantity,
                'gross' => number_format((float) $row->gross, 2, '.', ''),
                'net' => (string) $net,
                'cogs' => (string) $cogs,
                'margin' => (string) $margin,
                'marginPercent' => $marginPercent,
            ];
        }

        $grossProfit = $netTotal->minus($cogsTotal)->toScale(2, RoundingMode::HalfUp);
        $overallMargin = $netTotal->isPositive()
            ? (string) $grossProfit->multipliedBy(100)->dividedBy($netTotal, 1, RoundingMode::HalfUp)
            : null;

        return [
            $items,
            [
                'netRevenue' => (string) $netTotal,
                'totalCogs' => (string) $cogsTotal,
                'grossProfit' => (string) $grossProfit,
                'marginPercent' => $overallMargin,
                'costedLinePercent' => $lineTotal > 0 ? (int) round(($costedTotal / $lineTotal) * 100) : 0,
            ],
        ];
    }

    /**
     * Net collections grouped by tender type and configured payment method, with pending-verification counts.
     *
     * @return list<array{name: string, tenderType: string, tenderLabel: string, count: int, total: string, pendingCount: int, pendingTotal: string}>
     */
    private function paymentMethods(Property $property, string $from, string $to): array
    {
        $in = PosPaymentDirection::In->value;
        $pending = PosReconciliationStatus::PendingVerification->value;

        return array_values(DB::table('pos_order_payments')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_payments.pos_order_id')
            ->leftJoin('payment_methods', 'payment_methods.id', '=', 'pos_order_payments.payment_method_id')
            ->where('pos_order_payments.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_payments.status', PosPaymentStatus::Captured->value)
            ->selectRaw("
                pos_order_payments.tender_type as tender_type,
                coalesce(payment_methods.name, '') as method_name,
                sum(case when pos_order_payments.direction = ? then 1 else 0 end) as payment_count,
                sum(case when pos_order_payments.direction = ? then pos_order_payments.amount else -pos_order_payments.amount end) as total,
                sum(case when pos_order_payments.direction = ? and pos_order_payments.reconciliation_status = ? then 1 else 0 end) as pending_count,
                sum(case when pos_order_payments.direction = ? and pos_order_payments.reconciliation_status = ? then pos_order_payments.amount else 0 end) as pending_total
            ", [$in, $in, $in, $pending, $in, $pending])
            ->groupBy('pos_order_payments.tender_type', 'payment_methods.name')
            ->orderByDesc('total')
            ->get()
            ->map(function (object $row): array {
                $tender = PosTenderType::from((string) $row->tender_type);
                $methodName = trim((string) $row->method_name);

                return [
                    'name' => $methodName !== '' ? $methodName : $tender->label(),
                    'tenderType' => $tender->value,
                    'tenderLabel' => $tender->label(),
                    'count' => (int) $row->payment_count,
                    'total' => number_format((float) $row->total, 2, '.', ''),
                    'pendingCount' => (int) $row->pending_count,
                    'pendingTotal' => number_format((float) $row->pending_total, 2, '.', ''),
                ];
            })
            ->all());
    }

    /**
     * Individual POS payments still waiting for manual verification (offline static DuitNow QR or bypassed dynamic QR).
     *
     * @return list<array{id: int, orderId: int, orderNumber: ?string, outletName: string, businessDate: ?string, tenderLabel: string, amount: string, reference: ?string, paidAt: string}>
     */
    private function pendingPayments(Property $property, string $from, string $to): array
    {
        return array_values(DB::table('pos_order_payments')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_payments.pos_order_id')
            ->join('pos_outlets', 'pos_outlets.id', '=', 'pos_orders.pos_outlet_id')
            ->where('pos_order_payments.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_payments.status', PosPaymentStatus::Captured->value)
            ->where('pos_order_payments.direction', PosPaymentDirection::In->value)
            ->where('pos_order_payments.reconciliation_status', PosReconciliationStatus::PendingVerification->value)
            ->select([
                'pos_order_payments.id',
                'pos_orders.id as order_id',
                'pos_orders.order_number',
                'pos_outlets.name as outlet_name',
                'pos_orders.business_date',
                'pos_order_payments.tender_type',
                'pos_order_payments.amount',
                'pos_order_payments.reference',
                'pos_order_payments.paid_at',
            ])
            ->orderByDesc('pos_order_payments.paid_at')
            ->limit(100)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'orderId' => (int) $row->order_id,
                'orderNumber' => $row->order_number === null ? null : (string) $row->order_number,
                'outletName' => (string) $row->outlet_name,
                'businessDate' => $row->business_date === null ? null : (string) $row->business_date,
                'tenderLabel' => PosTenderType::from((string) $row->tender_type)->label(),
                'amount' => number_format((float) $row->amount, 2, '.', ''),
                'reference' => $row->reference === null ? null : (string) $row->reference,
                'paidAt' => CarbonImmutable::parse((string) $row->paid_at)->toIso8601String(),
            ])
            ->all());
    }

    /**
     * Sales and guest covers bucketed across local hours 00:00-23:59 in the property's timezone.
     *
     * @return list<array{hour: int, label: string, orders: int, covers: int, total: string}>
     */
    private function hourly(Property $property, string $from, string $to): array
    {
        $tz = $property->settings->time_zone ?: 'Asia/Kuala_Lumpur';

        $rows = DB::table('pos_orders')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->selectRaw("
                extract(hour from (coalesce(pos_orders.settled_at, pos_orders.opened_at) at time zone 'UTC' at time zone ?))::int as hour,
                sum(case when order_type = 'sale' then 1 else 0 end) as orders,
                sum(case when order_type = 'sale' then coalesce(guest_count, 1) else 0 end) as covers,
                sum(case when order_type = 'sale' then grand_total else -grand_total end) as total
            ", [$tz])
            ->groupBy('hour')
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->hour);

        $buckets = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $row = $rows->get($hour);
            $buckets[] = [
                'hour' => $hour,
                'label' => sprintf('%02d:00', $hour),
                'orders' => $row === null ? 0 : (int) $row->orders,
                'covers' => $row === null ? 0 : (int) $row->covers,
                'total' => $row === null ? '0.00' : number_format((float) $row->total, 2, '.', ''),
            ];
        }

        return $buckets;
    }

    /**
     * Sales, average check, discounts, tips, and voided orders per cashier/staff member.
     *
     * @return list<array{staffName: string, orders: int, total: string, averageOrder: ?string, discounts: string, tips: string, voidedOrders: int}>
     */
    private function staff(Property $property, string $from, string $to): array
    {
        $settled = PosOrderStatus::Settled->value;
        $voided = PosOrderStatus::Voided->value;

        return array_values(DB::table('pos_orders')
            ->leftJoin('users', 'users.id', '=', DB::raw('coalesce(pos_orders.closed_by_user_id, pos_orders.opened_by_user_id)'))
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->whereIn('pos_orders.status', [$settled, $voided])
            ->selectRaw("
                coalesce(users.name, 'QR / Self-order') as staff_name,
                sum(case when pos_orders.status = ? and pos_orders.order_type = 'sale' then 1 else 0 end) as orders,
                sum(case when pos_orders.status = ? then (case when pos_orders.order_type = 'sale' then pos_orders.grand_total else -pos_orders.grand_total end) else 0 end) as total,
                sum(case when pos_orders.status = ? then (case when pos_orders.order_type = 'sale' then pos_orders.discount_total else -pos_orders.discount_total end) else 0 end) as discounts,
                sum(case when pos_orders.status = ? and pos_orders.order_type = 'sale' then coalesce(pos_orders.tip_amount, 0) else 0 end) as tips,
                sum(case when pos_orders.status = ? then 1 else 0 end) as voided_orders
            ", [$settled, $settled, $settled, $settled, $voided])
            ->groupByRaw("coalesce(users.name, 'QR / Self-order')")
            ->orderByDesc('total')
            ->get()
            ->map(function (object $row): array {
                $orders = (int) $row->orders;
                $total = BigDecimal::of(number_format((float) $row->total, 2, '.', ''));

                return [
                    'staffName' => (string) $row->staff_name,
                    'orders' => $orders,
                    'total' => (string) $total,
                    'averageOrder' => $orders > 0 ? (string) $total->dividedBy($orders, 2, RoundingMode::HalfUp) : null,
                    'discounts' => number_format((float) $row->discounts, 2, '.', ''),
                    'tips' => number_format((float) $row->tips, 2, '.', ''),
                    'voidedOrders' => (int) $row->voided_orders,
                ];
            })
            ->all());
    }

    /**
     * Gratuity / tip totals collected on settled sales (distinct from service charge and excluded from SST).
     *
     * @return array{totalTips: string, tippedOrders: int}
     */
    private function tipSummary(Builder $orders): array
    {
        $row = $orders
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_orders.order_type', 'sale')
            ->selectRaw('coalesce(sum(pos_orders.tip_amount), 0) as total_tips, sum(case when pos_orders.tip_amount > 0 then 1 else 0 end) as tipped_orders')
            ->first();

        return [
            'totalTips' => number_format((float) ($row->total_tips ?? 0), 2, '.', ''),
            'tippedOrders' => (int) ($row->tipped_orders ?? 0),
        ];
    }

    /**
     * RMCD SST-02 tax breakdown by outlet, tax code, rate, and LHDN tax type.
     *
     * @return list<array{outletName: string, taxCode: string, taxName: string, taxRate: string, lhdnTaxType: ?string, isInclusive: bool, taxableBase: string, taxAmount: string}>
     */
    private function taxes(Property $property, string $from, string $to): array
    {
        return array_values(DB::table('pos_order_line_taxes')
            ->join('pos_order_lines', 'pos_order_lines.id', '=', 'pos_order_line_taxes.pos_order_line_id')
            ->join('pos_orders', 'pos_orders.id', '=', 'pos_order_lines.pos_order_id')
            ->join('pos_outlets', 'pos_outlets.id', '=', 'pos_orders.pos_outlet_id')
            ->where('pos_orders.property_id', $property->id)
            ->whereBetween('pos_orders.business_date', [$from, $to])
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->where('pos_order_lines.kitchen_status', '<>', 'voided')
            ->selectRaw("
                pos_outlets.name as outlet_name,
                pos_order_line_taxes.tax_code,
                pos_order_line_taxes.tax_name,
                pos_order_line_taxes.tax_rate,
                pos_order_line_taxes.lhdn_tax_type,
                pos_order_line_taxes.is_inclusive,
                sum(case when pos_orders.order_type = 'sale' then pos_order_line_taxes.taxable_base else -pos_order_line_taxes.taxable_base end) as taxable_base,
                sum(case when pos_orders.order_type = 'sale' then pos_order_line_taxes.tax_amount else -pos_order_line_taxes.tax_amount end) as tax_amount
            ")
            ->groupBy(
                'pos_outlets.name',
                'pos_order_line_taxes.tax_code',
                'pos_order_line_taxes.tax_name',
                'pos_order_line_taxes.tax_rate',
                'pos_order_line_taxes.lhdn_tax_type',
                'pos_order_line_taxes.is_inclusive',
            )
            ->orderBy('pos_outlets.name')
            ->orderBy('pos_order_line_taxes.tax_code')
            ->get()
            ->map(fn (object $row): array => [
                'outletName' => (string) $row->outlet_name,
                'taxCode' => (string) $row->tax_code,
                'taxName' => (string) $row->tax_name,
                'taxRate' => number_format((float) $row->tax_rate, 2, '.', ''),
                'lhdnTaxType' => $row->lhdn_tax_type === null ? null : (string) $row->lhdn_tax_type,
                'isInclusive' => (bool) $row->is_inclusive,
                'taxableBase' => number_format((float) $row->taxable_base, 2, '.', ''),
                'taxAmount' => number_format((float) $row->tax_amount, 2, '.', ''),
            ])
            ->all());
    }

    /**
     * Headline figures, added up from the outlet rows so they always match the outlet table.
     *
     * @param  array<array{name: string, total: string, orders: int, discounts: string}>  $byOutlet
     * @return array{total: string, orders: int, averageOrder: ?string, discounts: string}
     */
    private function summary(array $byOutlet): array
    {
        $total = BigDecimal::zero()->toScale(2);
        $discounts = BigDecimal::zero()->toScale(2);

        foreach ($byOutlet as $row) {
            $total = $total->plus($row['total']);
            $discounts = $discounts->plus($row['discounts']);
        }

        $count = array_sum(array_column($byOutlet, 'orders'));

        return [
            'total' => (string) $total,
            'orders' => $count,
            'averageOrder' => $count > 0 ? (string) $total->dividedBy($count, 2, RoundingMode::HalfUp) : null,
            'discounts' => (string) $discounts,
        ];
    }

    /**
     * Settled sales net of refunds per business date. Days without orders show as zero when the range is a year or less.
     *
     * @return list<array{date: string, total: string, orders: int}>
     */
    private function daily(Builder $orders, string $from, string $to): array
    {
        $rows = $orders
            ->where('pos_orders.status', PosOrderStatus::Settled->value)
            ->selectRaw("pos_orders.business_date as date, sum(case when order_type = 'sale' then grand_total else -grand_total end) as total, sum(case when order_type = 'sale' then 1 else 0 end) as orders")
            ->groupBy('pos_orders.business_date')
            ->orderBy('pos_orders.business_date')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->date => [
                'date' => (string) $row->date,
                'total' => number_format((float) $row->total, 2, '.', ''),
                'orders' => (int) $row->orders,
            ]]);

        $start = CarbonImmutable::parse($from);
        $end = CarbonImmutable::parse($to);

        if ($rows->isEmpty() || $start->diffInDays($end) > 366) {
            return array_values($rows->all());
        }

        $days = [];

        for ($day = $start; $day <= $end; $day = $day->addDay()) {
            $date = $day->toDateString();
            $days[] = $rows->get($date, ['date' => $date, 'total' => '0.00', 'orders' => 0]);
        }

        return $days;
    }
}
