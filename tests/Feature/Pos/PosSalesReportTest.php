<?php

use App\Actions\Pos\ReceiveStockPurchase;
use App\Actions\Pos\SavePosIngredient;
use App\Actions\Pos\SavePosRecipe;
use App\Actions\Pos\SettlePosOrder;
use App\Data\Pos\PosTenderInputData;
use App\Enums\PosOrderStatus;
use App\Enums\PosOrderType;
use App\Enums\PosTenderType;
use App\Models\PosOrder;

require_once __DIR__.'/../Support/PosTerminalSetup.php';

it('shows headline figures net of refunds and one row per day of the range', function () {
    $setup = nativePosSetup();
    $order = fn (array $attributes) => PosOrder::factory()->create([
        'property_id' => $setup['property']->id,
        'pos_outlet_id' => $setup['outlet']->id,
        'status' => PosOrderStatus::Settled,
        ...$attributes,
    ]);

    $order(['business_date' => '2026-10-12', 'grand_total' => '100.00', 'discount_total' => '5.00']);
    $order(['business_date' => '2026-10-14', 'grand_total' => '50.01']);
    $order(['business_date' => '2026-10-14', 'grand_total' => '20.00', 'order_type' => PosOrderType::Refund]);
    $order(['business_date' => '2026-10-14', 'grand_total' => '999.00', 'status' => PosOrderStatus::Voided]);

    $this->actingAs($setup['manager'])
        ->get(route('reports.pos-sales', [$setup['property']->code, 'from' => '2026-10-12', 'to' => '2026-10-14']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('summary', ['total' => '130.01', 'orders' => 2, 'averageOrder' => '65.01', 'discounts' => '5.00'])
            ->where('daily', [
                ['date' => '2026-10-12', 'total' => '100.00', 'orders' => 1],
                ['date' => '2026-10-13', 'total' => '0.00', 'orders' => 0],
                ['date' => '2026-10-14', 'total' => '30.01', 'orders' => 1],
            ]));
});

it('has no average order and no daily rows without sales', function () {
    $setup = nativePosSetup();

    $this->actingAs($setup['manager'])
        ->get(route('reports.pos-sales', $setup['property']->code))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tab', 'overview')->where('summary.averageOrder', null)->where('summary.total', '0.00')->where('daily', []));
});

it('opens a bookmarked POS sales tab with its date range', function () {
    $setup = nativePosSetup();
    $dates = ['from' => '2026-10-12', 'to' => '2026-10-14'];
    $url = route('reports.pos-sales', [$setup['property']->code, ...$dates, 'tab' => 'payments']);

    $this->actingAs($setup['manager'])->get($url)
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('tab', 'payments')->where('filters', $dates));
});

it('rejects a date that is not a date and falls back to the defaults for an empty one', function () {
    $setup = nativePosSetup();
    $code = $setup['property']->code;

    $this->actingAs($setup['manager'])->get(route('reports.pos-sales', [$code, 'from' => 'nope']))->assertSessionHasErrors('from');
    $this->actingAs($setup['manager'])->get(route('reports.pos-sales', [$code]).'?from=&to=')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('filters', ['from' => '2026-10-01', 'to' => '2026-10-14']));
});

it('computes item COGS margin, payment mix, hourly buckets, staff performance, SST summary, and streams CSV exports', function () {
    require_once __DIR__.'/../Support/PosOrderSetup.php';

    $s = posOrderSetup();
    $rice = app(SavePosIngredient::class)($s['manager'], $s['property'], 'Beef Cut', 'g', 'kg', '1000', null, null, true)->model;
    app(ReceiveStockPurchase::class)($s['manager'], $s['property'], $s['outlet'], $rice, '10', '40.00');
    app(SavePosRecipe::class)($s['manager'], $s['property'], $s['steak'], [$rice->id => '200']);

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak'], 2);

    $settled = app(SettlePosOrder::class)(
        $s['manager'],
        $s['property'],
        $order->refresh(),
        [new PosTenderInputData(PosTenderType::Cash, (string) $order->grand_total, tenderedAmount: '300.00')],
    );
    expect($settled->isRefused())->toBeFalse();

    $date = $order->refresh()->business_date->toDateString();
    $code = $s['property']->code;

    $this->actingAs($s['manager'])
        ->get(route('reports.pos-sales', [$code, 'from' => $date, 'to' => $date]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('byItem.0.itemName', 'Steak')
            ->where('byItem.0.cogs', '16.00')
            ->where('cogsSummary.totalCogs', '16.00')
            ->where('byPaymentMethod.0.tenderType', 'cash')
            ->has('byHour', 24)
            ->where('byStaff.0.staffName', $s['manager']->name));

    foreach (['summary', 'items', 'payments', 'hourly', 'staff', 'taxes'] as $section) {
        $response = $this->actingAs($s['manager'])
            ->get(route('reports.pos-sales.export', [$code, 'from' => $date, 'to' => $date, 'section' => $section]))
            ->assertOk();

        expect($response->headers->get('content-type'))->toContain('text/csv')
            ->and($response->streamedContent())->toStartWith("\xEF\xBB\xBF");
    }

    $shiftCsv = $this->actingAs($s['manager'])
        ->get(route('finance.pos-shifts.export', [$code, $s['shift']->id]))
        ->assertOk()
        ->streamedContent();

    expect($shiftCsv)->toContain($s['shift']->shift_number);
});
