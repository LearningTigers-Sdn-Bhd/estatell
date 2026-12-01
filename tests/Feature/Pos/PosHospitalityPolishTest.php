<?php

use App\Actions\Pos\ImportPosMenuCsv;
use App\Actions\Pos\SavePosCategory;
use App\Actions\Pos\SavePosItem;
use App\Actions\Pos\SettlePosOrder;
use App\Data\Pos\PosCategoryInputData;
use App\Data\Pos\PosItemInputData;
use App\Data\Pos\PosItemVariantInputData;
use App\Data\Pos\PosTenderInputData;
use App\Enums\PosTenderType;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\PosOrderPayment;
use App\Services\Pos\OutletMenuSnapshot;
use App\Services\Pos\PosSalesReport;
use App\Services\Pos\QrMenu;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../Support/PosOrderSetup.php';

it('saves EN/BM/ZH translations on categories and items and exposes them to OutletMenuSnapshot and QrMenu', function () {
    $s = posOrderSetup();

    $cat = app(SavePosCategory::class)($s['manager'], $s['property'], new PosCategoryInputData(
        name: 'Local Favourites',
        transactionCodeId: $s['food']->id,
        translations: [
            'ms' => ['name' => 'Hidangan Tempatan'],
            'zh' => ['name' => '本地美食'],
        ],
    ))->model;

    $item = app(SavePosItem::class)($s['manager'], $s['property'], new PosItemInputData(
        name: 'Nasi Lemak',
        posCategoryId: $cat->id,
        description: 'Fragrant coconut rice with sambal',
        translations: [
            'ms' => ['name' => 'Nasi Lemak Istimewa', 'description' => 'Nasi santan wangi bersama sambal'],
            'zh' => ['name' => '特色椰浆饭', 'description' => '香浓椰浆饭配叁巴辣酱'],
        ],
        variants: [new PosItemVariantInputData('18.00', 'Regular')],
    ))->model;

    expect($cat->translations['ms']['name'])->toBe('Hidangan Tempatan')
        ->and($item->translations['zh']['name'])->toBe('特色椰浆饭');

    $snapshot = app(OutletMenuSnapshot::class)($s['outlet']);
    $qrMenu = app(QrMenu::class)($snapshot['categories']);
    $localCat = collect($qrMenu)->firstWhere('id', $cat->id);
    expect($localCat['translations']['ms']['name'])->toBe('Hidangan Tempatan')
        ->and($localCat['translations']['zh']['name'])->toBe('本地美食')
        ->and($localCat['items'][0]['translations']['ms']['name'])->toBe('Nasi Lemak Istimewa')
        ->and($localCat['items'][0]['translations']['zh']['description'])->toBe('香浓椰浆饭配叁巴辣酱');

    $snapCat = collect($snapshot['categories'])->firstWhere('id', $cat->id);
    $snapItem = collect($snapCat['items'])->firstWhere('id', $item->id);
    expect($snapItem['translations']['zh']['name'])->toBe('特色椰浆饭');
});

it('captures tipping separately from SST and service charge and reports tips by staff', function () {
    $s = posOrderSetup();
    $s['outlet']->forceFill(['tipping_enabled' => true, 'tip_presets' => [5, 10, 15]])->save();

    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']); // RM 100.00 + SC + Tax
    $order->refresh();
    $expectedTax = $order->tax_total;
    $expectedSc = $order->service_charge_total;
    $expectedGrand = $order->grand_total;

    $settled = app(SettlePosOrder::class)(
        $s['manager'],
        $s['property'],
        $order,
        [new PosTenderInputData(PosTenderType::Cash, (string) $expectedGrand, tenderedAmount: '200.00', tipAmount: '12.50')],
    );

    expect($settled->isRefused())->toBeFalse();
    $order->refresh();
    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();

    expect($order->tip_amount)->toBe('12.50')
        ->and($order->tax_total)->toBe($expectedTax)
        ->and($order->service_charge_total)->toBe($expectedSc)
        ->and($order->grand_total)->toBe($expectedGrand)
        ->and($payment->tip_amount)->toBe('12.50');

    $today = $order->business_date->toDateString();
    $report = app(PosSalesReport::class)->forRange($s['property'], $today, $today);

    expect($report['tipSummary']['totalTips'])->toBe('12.50')
        ->and($report['tipSummary']['tippedOrders'])->toBe(1)
        ->and($report['byStaff'][0]['tips'])->toBe('12.50');

    // Staff CSV export includes Tips / Gratuity column.
    $response = $this->actingAs($s['manager'])
        ->get(route('reports.pos-sales.export', [$s['property']->code, 'from' => $today, 'to' => $today, 'section' => 'staff']))
        ->assertOk();
    expect($response->streamedContent())->toContain('Tips / Gratuity')
        ->and($response->streamedContent())->toContain('12.50');
});

it('exports and bulk-imports menu categories, items, variants, and EN/BM/ZH translations via CSV', function () {
    $s = posOrderSetup();

    $exportResponse = $this->actingAs($s['manager'])
        ->get(route('settings.pos.menu.export', $s['property']->code))
        ->assertOk();
    $exported = $exportResponse->streamedContent();
    expect($exported)->toContain('Category,Item,Variant,SKU,Barcode,Price')
        ->and($exported)->toContain('Steak');

    $csv = implode("\n", [
        'Category,Item,Variant,SKU,Barcode,Price,Pricing_Type,Description,Active,Category_MS,Category_ZH,Item_MS,Item_ZH,Description_MS,Description_ZH',
        'Drinks,Teh Tarik,Hot,DRK-01,,6.50,fixed,Pulled milk tea,yes,Minuman,饮品,Teh Tarik Panas,拉茶,Teh susu tarik,热拉茶',
        'Drinks,Teh Tarik,Iced,DRK-02,,7.50,fixed,Pulled milk tea,yes,Minuman,饮品,Teh Tarik Panas,拉茶,Teh susu tarik,热拉茶',
    ]);

    $file = UploadedFile::fake()->createWithContent('menu.csv', $csv);
    $this->actingAs($s['manager'])
        ->post(route('settings.pos.menu.import', $s['property']->code), [
            'file' => $file,
            'transaction_code_id' => $s['food']->id,
        ])
        ->assertRedirect();

    $drinks = PosCategory::query()->where('property_id', $s['property']->id)->where('name', 'Drinks')->sole();
    $teh = PosItem::query()->where('pos_category_id', $drinks->id)->where('name', 'Teh Tarik')->with('variants')->sole();

    expect($drinks->translations['ms']['name'])->toBe('Minuman')
        ->and($drinks->translations['zh']['name'])->toBe('饮品')
        ->and($teh->translations['zh']['name'])->toBe('拉茶')
        ->and($teh->variants)->toHaveCount(2)
        ->and($teh->variants->pluck('price', 'name')->all())->toBe(['Hot' => '6.50', 'Iced' => '7.50']);

    // Re-importing with updated price updates existing variant instead of duplicating.
    $updatedCsv = implode("\n", [
        'Category,Item,Variant,SKU,Barcode,Price',
        'Drinks,Teh Tarik,Hot,DRK-01,,7.00',
    ]);
    $res = app(ImportPosMenuCsv::class)($s['manager'], $s['property'], UploadedFile::fake()->createWithContent('update.csv', $updatedCsv), $s['food']->id);
    expect($res['error'])->toBeNull()
        ->and($res['updatedVariants'])->toBe(1)
        ->and($teh->variants()->where('name', 'Hot')->sole()->price)->toBe('7.00');
});
