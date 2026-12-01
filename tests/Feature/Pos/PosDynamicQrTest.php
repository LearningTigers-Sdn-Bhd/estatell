<?php

use App\Actions\Payments\ProcessCurlecEvent;
use App\Actions\Pos\CreatePosDynamicQr;
use App\Actions\Pos\SettlePosOrder;
use App\Data\Pos\PosTenderInputData;
use App\Enums\PaymentMode;
use App\Enums\PosDynamicQrStatus;
use App\Enums\PosReconciliationStatus;
use App\Enums\PosTenderType;
use App\Models\GatewayEvent;
use App\Models\PaymentMethod;
use App\Models\PosDynamicQr;
use App\Models\PosOrderPayment;
use App\Models\PosOutletPaymentMethod;
use App\Services\Pos\CustomerDisplay;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/../Support/PosOrderSetup.php';

function posDynamicQrSetup(): array
{
    $s = posOrderSetup();
    $s['outlet']->forceFill(['dynamic_duitnow_enabled' => true])->save();
    $duitnow = PaymentMethod::factory()->create(['property_id' => $s['property']->id, 'name' => 'DuitNow QR', 'active' => true]);
    PosOutletPaymentMethod::factory()->create([
        'property_id' => $s['property']->id,
        'pos_outlet_id' => $s['outlet']->id,
        'payment_method_id' => $duitnow->id,
        'tender_type' => PosTenderType::DuitNowQr,
        'active' => true,
    ]);

    config([
        'services.curlec.base_url' => 'https://api.curlec.test/v1',
        'services.curlec.key_id' => 'rzp_live_test_key',
        'services.curlec.key_secret' => 'rzp_live_test_secret',
    ]);

    return [...$s, 'duitnow' => $duitnow];
}

it('creates a dynamic DuitNow QR via Curlec, shows it on CFD, and cancels any earlier pending QR', function () {
    $s = posDynamicQrSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $order->refresh();

    Http::fake([
        'https://api.curlec.test/v1/payments/qr_codes' => Http::sequence()
            ->push(['id' => 'qr_first_001', 'image_content' => '000201010212DUITNOW_FIRST', 'image_url' => 'https://cdn.curlec.test/qr1.png'], 200)
            ->push(['id' => 'qr_second_002', 'image_content' => '000201010212DUITNOW_SECOND', 'image_url' => 'https://cdn.curlec.test/qr2.png'], 200),
        'https://api.curlec.test/v1/payments/qr_codes/qr_first_001/close' => Http::response(['id' => 'qr_first_001', 'status' => 'closed'], 200),
    ]);

    $first = app(CreatePosDynamicQr::class)($s['manager'], $s['property'], $order);
    expect($first->isRefused())->toBeFalse()
        ->and($first->model)->toBeInstanceOf(PosDynamicQr::class)
        ->and($first->model->provider_qr_id)->toBe('qr_first_001')
        ->and($first->model->amount)->toBe((string) $order->grand_total);

    $cfd = app(CustomerDisplay::class)->stateFor($s['property'], $s['register']->refresh());
    expect($cfd['mode'])->toBe('checkout')
        ->and($cfd['dynamicQr']['id'])->toBe($first->model->id)
        ->and($cfd['dynamicQr']['status'])->toBe('pending')
        ->and($cfd['dynamicQr']['qrSvg'])->toContain('<svg');

    $second = app(CreatePosDynamicQr::class)($s['manager'], $s['property'], $order);
    expect($second->isRefused())->toBeFalse()
        ->and($first->model->refresh()->status)->toBe(PosDynamicQrStatus::Cancelled)
        ->and($second->model->provider_qr_id)->toBe('qr_second_002');
});

it('verifies dynamic DuitNow QR on qr_code.credited webhook and settles payment as verified', function () {
    $s = posDynamicQrSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $order->refresh();

    Http::fake([
        'https://api.curlec.test/v1/payments/qr_codes' => Http::response([
            'id' => 'qr_paid_789',
            'image_content' => '000201010212DUITNOW_PAID',
        ], 200),
    ]);

    $qr = app(CreatePosDynamicQr::class)($s['manager'], $s['property'], $order)->model;
    $beforeVersion = app(CustomerDisplay::class)->version($s['register']->id);

    $event = GatewayEvent::query()->create([
        'gateway_account' => 'curlec_main',
        'mode' => PaymentMode::Live,
        'event_id' => 'evt_qr_paid_789',
        'event_type' => 'qr_code.credited',
        'payload' => [
            'event' => 'qr_code.credited',
            'payload' => [
                'qr_code' => ['entity' => ['id' => 'qr_paid_789']],
                'payment' => ['entity' => ['id' => 'pay_duitnow_999']],
            ],
        ],
    ]);

    expect(app(ProcessCurlecEvent::class)($event))->toBeTrue()
        ->and($qr->refresh()->status)->toBe(PosDynamicQrStatus::Paid)
        ->and($qr->gateway_payment_id)->toBe('pay_duitnow_999')
        ->and(app(CustomerDisplay::class)->version($s['register']->id))->not->toBe($beforeVersion);

    $settled = app(SettlePosOrder::class)(
        $s['manager'],
        $s['property'],
        $order->refresh(),
        [new PosTenderInputData(PosTenderType::DuitNowQr, (string) $order->grand_total, paymentMethodId: $s['duitnow']->id)],
    );

    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();
    expect($settled->isRefused())->toBeFalse()
        ->and($payment->reconciliation_status)->toBe(PosReconciliationStatus::Verified)
        ->and($payment->reference)->toBe('pay_duitnow_999');
});

it('flags unverified DuitNow QR settlements as pending verification and lets Finance verify them', function () {
    $s = posDynamicQrSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);
    $order->refresh();

    // Cashier settles DuitNow QR without a confirmed dynamic QR webhook -> flagged pending verification.
    $settled = app(SettlePosOrder::class)(
        $s['manager'],
        $s['property'],
        $order,
        [new PosTenderInputData(PosTenderType::DuitNowQr, (string) $order->grand_total, paymentMethodId: $s['duitnow']->id)],
    );

    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();
    expect($settled->isRefused())->toBeFalse()
        ->and($payment->reconciliation_status)->toBe(PosReconciliationStatus::PendingVerification);

    $this->actingAs($s['manager'])
        ->post(route('finance.pos-payments.verify', [$s['property']->code, $payment->id]), ['reference' => 'MBB-12345'])
        ->assertRedirect();

    expect($payment->refresh()->reconciliation_status)->toBe(PosReconciliationStatus::Verified)
        ->and($payment->reference)->toBe('MBB-12345');
});

it('refuses dynamic DuitNow QR when disabled on the outlet or when Curlec is unconfigured', function () {
    $s = posDynamicQrSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);

    $s['outlet']->forceFill(['dynamic_duitnow_enabled' => false])->save();
    expect(app(CreatePosDynamicQr::class)($s['manager'], $s['property'], $order->refresh())->refusal)->toBe('dynamic_duitnow_disabled');

    $s['outlet']->forceFill(['dynamic_duitnow_enabled' => true])->save();
    config(['services.curlec.key_id' => '', 'services.curlec.key_secret' => '']);
    expect(app(CreatePosDynamicQr::class)($s['manager'], $s['property'], $order->refresh())->refusal)->toBe('curlec_not_configured');
});
