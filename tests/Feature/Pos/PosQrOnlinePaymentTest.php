<?php

use App\Actions\Payments\ProcessCurlecEvent;
use App\Actions\Pos\BatchCreatePosTables;
use App\Actions\Pos\CompleteQrOnlinePayment;
use App\Actions\Pos\CreatePosOrder;
use App\Actions\Pos\IssueRoomQrSession;
use App\Actions\Pos\IssueTableQrSession;
use App\Actions\Pos\SavePosFloor;
use App\Actions\Pos\SettlePosOrder;
use App\Actions\Pos\StartQrOnlinePayment;
use App\Enums\PaymentMode;
use App\Enums\PosKitchenStatus;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOperationMode;
use App\Enums\PosOrderStatus;
use App\Enums\PosQrSessionKind;
use App\Enums\PosTenderType;
use App\Models\GatewayEvent;
use App\Models\Guest;
use App\Models\PaymentMethod;
use App\Models\PosOnlinePayment;
use App\Models\PosOrder;
use App\Models\PosOrderPayment;
use App\Models\PosOutletPaymentMethod;
use App\Models\PosQrSession;
use App\Models\PosTable;
use App\Models\UnitGuest;
use App\Notifications\PosPaymentUnapplied;
use App\Services\Pos\UnappliedPosPayments;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/PosOrderSetup.php';

beforeEach(fn () => Cache::flush());

function posQrOnlinePaySetup(): array
{
    $s = posOrderSetup();
    $s['outlet']->forceFill([
        'qr_online_payment_enabled' => true,
        'tipping_enabled' => true,
        'tip_presets' => [5, 10, 15],
    ])->save();

    $duitnow = PaymentMethod::factory()->create(['property_id' => $s['property']->id, 'name' => 'DuitNow QR', 'active' => true]);
    PosOutletPaymentMethod::factory()->create([
        'property_id' => $s['property']->id,
        'pos_outlet_id' => $s['outlet']->id,
        'payment_method_id' => $duitnow->id,
        'tender_type' => PosTenderType::DuitNowQr,
        'active' => true,
    ]);

    $floor = app(SavePosFloor::class)($s['manager'], $s['property'], $s['outlet'], null, 'Indoor')->model;
    app(BatchCreatePosTables::class)($s['manager'], $s['property'], $floor, 'a', 1, 2, 4);
    $table = PosTable::query()->where('pos_floor_id', $floor->id)->where('code', 'A01')->sole();

    config([
        'services.curlec.base_url' => 'https://api.curlec.test/v1',
        'services.curlec.key_id' => 'rzp_live_test_key',
        'services.curlec.key_secret' => 'rzp_live_test_secret',
    ]);

    return [...$s, 'table' => $table, 'duitnow' => $duitnow];
}

it('exposes the open check on Table QR and lets the guest pay online with a tip via Curlec verify callback', function () {
    $s = posQrOnlinePaySetup();
    $s['outlet']->forceFill(['operation_mode' => PosOperationMode::PayFirst, 'qr_auto_accept' => true])->save();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $this->post(route('qr.table.orders', $session->token), ['lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1]]])->assertRedirect();
    $order = PosOrder::query()->sole();

    $this->get(route('qr.table.show', $session->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('qr/table')
            ->where('openCheck.id', $order->id)
            ->where('openCheck.grandTotal', (string) $order->grand_total)
            ->where('openCheck.canPayOnline', true)
            ->where('openCheck.awaitingPayment', true)
            ->where('openCheck.lines.0.status', PosKitchenStatus::Draft->value)
            ->where('openCheck.tippingEnabled', true));

    Http::fake([
        'https://api.curlec.test/v1/orders' => Http::response(['id' => 'order_curlec_qr_001'], 200),
    ]);

    $startResponse = $this->postJson(route('qr.table.pay.start', $session->token), [
        'tip_amount' => '10.00',
    ])->assertOk();

    $expectedMinor = (int) round(((float) $order->grand_total + 10.0) * 100);
    $startResponse->assertJson([
        'key' => 'rzp_live_test_key',
        'order_id' => 'order_curlec_qr_001',
        'amount' => $expectedMinor,
        'currency' => 'MYR',
        'callback_url' => route('qr.table.pay.verify', $session->token),
    ]);

    $onlinePayment = PosOnlinePayment::query()->where('gateway_order_id', 'order_curlec_qr_001')->sole();
    expect($onlinePayment->status)->toBe(PosOnlinePaymentStatus::Pending)
        ->and($onlinePayment->amount)->toBe((string) $order->grand_total)
        ->and($onlinePayment->tip_amount)->toBe('10.00');

    // Laravel normally skips request forgery checks in feature tests.
    $this->app->instance('env', 'local');
    $signature = hash_hmac('sha256', 'order_curlec_qr_001|pay_curlec_qr_001', 'rzp_live_test_secret');
    $this->post(route('qr.table.pay.verify', $session->token), [
        'razorpay_order_id' => 'order_curlec_qr_001',
        'razorpay_payment_id' => 'pay_curlec_qr_001',
        'razorpay_signature' => $signature,
    ], ['Sec-Fetch-Site' => 'cross-site'])->assertRedirect(route('qr.table.show', $session->token));

    $order->refresh();
    $payment = PosOrderPayment::query()->where('pos_order_id', $order->id)->sole();
    expect($order->status)->toBe(PosOrderStatus::Settled)
        ->and($order->lines()->sole()->kitchen_status)->toBe(PosKitchenStatus::Fired)
        ->and($order->tip_amount)->toBe('10.00')
        ->and($payment->amount)->toBe((string) $order->grand_total)
        ->and($payment->tip_amount)->toBe('10.00')
        ->and($payment->reference)->toBe('pay_curlec_qr_001')
        ->and($onlinePayment->refresh()->status)->toBe(PosOnlinePaymentStatus::Paid)
        ->and($session->refresh()->revoked_at)->not->toBeNull();

    $this->get(route('qr.table.show', $session->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('qr/table')
            ->where('status', 'paid')
            ->where('openCheck', null)
            ->where('categories', []));
});

it('requires request forgery protection when starting QR checkout', function (string $route) {
    $this->app->instance('env', 'local');

    $this->postJson(route($route, str_repeat('A', 32)), [], ['Sec-Fetch-Site' => 'cross-site'])
        ->assertStatus(419);
})->with(['qr.table.pay.start', 'qr.room.pay.start']);

it('rejects a tampered Curlec signature and leaves the check open', function () {
    $s = posQrOnlinePaySetup();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $order = app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 2, null, $s['table'])->model;
    posAddLine($s, $order, $s['steak']);

    Http::fake([
        'https://api.curlec.test/v1/orders' => Http::response(['id' => 'order_curlec_bad_sig'], 200),
    ]);

    app(StartQrOnlinePayment::class)($session);

    $this->app->instance('env', 'local');
    $this->post(route('qr.table.pay.verify', $session->token), [
        'razorpay_order_id' => 'order_curlec_bad_sig',
        'razorpay_payment_id' => 'pay_fake_001',
        'razorpay_signature' => 'invalid-signature',
    ], ['Sec-Fetch-Site' => 'cross-site'])->assertRedirect(route('qr.table.show', $session->token));

    expect($order->refresh()->status)->toBe(PosOrderStatus::Open)
        ->and(PosOnlinePayment::query()->where('gateway_order_id', 'order_curlec_bad_sig')->sole()->status)->toBe(PosOnlinePaymentStatus::Pending);
});

it('settles a QR online payment via Curlec order.paid webhook if the guest closes the browser before redirect', function () {
    $s = posQrOnlinePaySetup();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    $order = app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 2, null, $s['table'])->model;
    posAddLine($s, $order, $s['steak']);

    Http::fake([
        'https://api.curlec.test/v1/orders' => Http::response(['id' => 'order_curlec_webhook_01'], 200),
    ]);

    app(StartQrOnlinePayment::class)($session, null, '5.00');

    $event = GatewayEvent::query()->create([
        'gateway_account' => 'curlec_main',
        'mode' => PaymentMode::Live,
        'event_id' => 'evt_order_paid_pos_01',
        'event_type' => 'order.paid',
        'payload' => [
            'event' => 'order.paid',
            'payload' => [
                'order' => ['entity' => ['id' => 'order_curlec_webhook_01']],
                'payment' => ['entity' => ['id' => 'pay_webhook_pos_01']],
            ],
        ],
    ]);

    expect(app(ProcessCurlecEvent::class)($event))->toBeTrue()
        ->and($order->refresh()->status)->toBe(PosOrderStatus::Settled)
        ->and($order->tip_amount)->toBe('5.00')
        ->and($session->refresh()->revoked_at)->not->toBeNull();

    $this->get(route('qr.table.show', $session->token))
        ->assertInertia(fn (Assert $page) => $page->where('status', 'paid'));
});

it('supports Room QR online self-payment after room PIN verification and refuses when disabled', function () {
    $s = posQrOnlinePaySetup();
    $guest = Guest::factory()->create(['property_id' => $s['property']->id, 'full_name' => 'Aisha Rahman']);
    UnitGuest::factory()->primary()->create(['reservation_unit_id' => $s['unit']->id, 'guest_id' => $guest->id]);
    $pin = app(IssueRoomQrSession::class)($s['property']->id, $s['unit']->id);
    $roomSession = PosQrSession::query()->where('kind', PosQrSessionKind::Room->value)->whereNull('revoked_at')->sole();

    $order = app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 1, $s['unit'])->model;
    posAddLine($s, $order, $s['steak']);

    // Unverified guest session cannot start Room QR online payment.
    $this->postJson(route('qr.room.pay.start', $roomSession->token), ['outlet_id' => $s['outlet']->id])
        ->assertForbidden();

    // Verify room PIN first.
    $this->post(route('qr.room.unlock', $roomSession->token), ['pin' => $pin, 'last_name' => 'Rahman'])
        ->assertRedirect();

    Http::fake([
        'https://api.curlec.test/v1/orders' => Http::response(['id' => 'order_curlec_room_01'], 200),
    ]);

    $this->postJson(route('qr.room.pay.start', $roomSession->token), ['outlet_id' => $s['outlet']->id])
        ->assertOk()
        ->assertJson(['order_id' => 'order_curlec_room_01']);

    $this->app->instance('env', 'local');
    $signature = hash_hmac('sha256', 'order_curlec_room_01|pay_curlec_room_01', 'rzp_live_test_secret');
    $this->post(route('qr.room.pay.verify', ['token' => $roomSession->token, 'outlet' => $s['outlet']->id]), [
        'razorpay_order_id' => 'order_curlec_room_01',
        'razorpay_payment_id' => 'pay_curlec_room_01',
        'razorpay_signature' => $signature,
    ], ['Sec-Fetch-Site' => 'cross-site'])->assertRedirect();

    expect($order->refresh()->status)->toBe(PosOrderStatus::Settled);

    // Refused cleanly when qr_online_payment_enabled is off.
    $s['outlet']->forceFill(['qr_online_payment_enabled' => false])->save();
    $secondOrder = app(CreatePosOrder::class)($s['manager'], $s['property'], $s['shift'], $s['dineIn'], (string) Str::uuid(), 1, $s['unit'])->model;
    posAddLine($s, $secondOrder, $s['steak']);
    expect(app(StartQrOnlinePayment::class)($roomSession, $s['outlet'])->refusal)->toBe('qr_online_payment_disabled');
});

/** An open pay-later table check with one steak and a started online payment for its total. */
function posStartedOnlinePayment(array $s): PosOnlinePayment
{
    $s['outlet']->forceFill(['operation_mode' => PosOperationMode::PayLater])->save();
    $session = app(IssueTableQrSession::class)($s['manager'], $s['property'], $s['table'])->model;
    test()->post(route('qr.table.orders', $session->token), ['lines' => [['variant_id' => $s['steak']->id, 'quantity' => 1]]]);
    Http::fake(['https://api.curlec.test/v1/orders' => Http::response(['id' => 'order_unapplied'], 200)]);

    return app(StartQrOnlinePayment::class)($session->fresh())->model;
}

it('flags money Curlec took for a bill that changed, and tells staff once', function () {
    Notification::fake();
    $s = posQrOnlinePaySetup();
    $payment = posStartedOnlinePayment($s);
    posAddLine($s, $payment->order, $s['mocha']);

    $complete = fn () => app(CompleteQrOnlinePayment::class)(PaymentMode::Live, 'order_unapplied', 'pay_late');

    expect($complete()->refusal)->toBe('online_payment_unapplied')
        ->and($complete()->refusal)->toBe('online_payment_unapplied')
        ->and($payment->refresh()->status)->toBe(PosOnlinePaymentStatus::Unapplied)
        ->and($payment->order->refresh()->status)->toBe(PosOrderStatus::Open);
    Notification::assertSentToTimes($s['manager'], PosPaymentUnapplied::class, 1);
});

it('flags a second payment for a bill already paid another way, and lets finance mark it handled', function () {
    Notification::fake();
    $s = posQrOnlinePaySetup();
    $payment = posStartedOnlinePayment($s);
    $order = $payment->order;
    app(SettlePosOrder::class)($s['manager'], $s['property'], $order, [posCard((string) $order->grand_total)]);

    expect(app(CompleteQrOnlinePayment::class)(PaymentMode::Live, 'order_unapplied', 'pay_double')->refusal)->toBe('online_payment_unapplied')
        ->and(app(UnappliedPosPayments::class)->for($s['property']))->toHaveCount(1);

    $this->actingAs($s['manager'])->post(route('finance.pos-unapplied.resolve', [$s['property']->code, 'online', $payment->id]), ['note' => 'Refunded in Curlec'])->assertRedirect();

    expect($payment->refresh()->status)->toBe(PosOnlinePaymentStatus::Resolved)
        ->and(app(UnappliedPosPayments::class)->for($s['property']))->toBe([]);
});

it('keeps a payment applied when the webhook follows the callback', function () {
    $s = posQrOnlinePaySetup();
    $payment = posStartedOnlinePayment($s);
    $complete = fn () => app(CompleteQrOnlinePayment::class)(PaymentMode::Live, 'order_unapplied', 'pay_once');

    expect($complete()->isRefused())->toBeFalse()
        ->and($complete()->isRefused())->toBeFalse()
        ->and($payment->refresh()->status)->toBe(PosOnlinePaymentStatus::Paid);
});
