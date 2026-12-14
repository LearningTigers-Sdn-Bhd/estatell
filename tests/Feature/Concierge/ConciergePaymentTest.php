<?php

use App\Actions\Payments\RequestOnlineRefund;
use App\Enums\GatewayPaymentStatus;
use App\Enums\GatewayRefundStatus;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentPurpose;
use App\Enums\SystemTransactionCode;
use App\Models\ConciergeQuote;
use App\Models\ConciergeQuoteRoom;
use App\Models\Folio;
use App\Models\GatewayPayment;
use App\Models\GatewayRefund;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ReservationUnit;
use App\Models\Room;
use App\Models\TransactionCode;
use App\Services\Concierge\ConciergeQuoteStays;
use App\Services\Payments\CurlecGateway;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/../Support/ConciergeSetup.php';
require_once __DIR__.'/../Support/CurlecSetup.php';
require_once __DIR__.'/../Support/ConciergeQuoteSetup.php';

/**
 * A stay that owes a RM 100 deposit, with the ID done, an Online payment method and the fake gateway.
 *
 * @return array<string, mixed> The `conciergeSetup()` keys plus `online` and `gateway`.
 */
function conciergePaymentSetup(): array
{
    config(['services.curlec.key_id' => 'rzp_test_key', 'services.curlec.key_secret' => CURLEC_KEY_SECRET, 'services.curlec.webhook_secret' => CURLEC_WEBHOOK_SECRET, 'services.curlec.account' => 'primary']);

    $setup = conciergeSetup();
    $property = $setup['property'];
    $property->settings->forceFill(['security_deposit_amount' => '100.00'])->save();
    conciergeIdentityDone($setup['guest']);
    Folio::factory()->forUnit($setup['unit'])->create(['property_id' => $property->id, 'reservation_id' => $setup['unit']->reservation_id]);

    $code = TransactionCode::factory()->for($property)->system(SystemTransactionCode::OnlinePayment)->create();
    $online = PaymentMethod::factory()->create(['property_id' => $property->id, 'transaction_code_id' => $code->id, 'name' => 'Online', 'type' => PaymentMethodType::Online, 'requires_reference' => false]);
    $gateway = new FakeCurlecGateway;
    app()->instance(CurlecGateway::class, $gateway);

    return [...$setup, 'online' => $online, 'gateway' => $gateway];
}

it('creates the order for what is due and gives the page what its checkout needs', function () {
    ['token' => $token, 'unit' => $unit, 'gateway' => $gateway] = conciergePaymentSetup();

    $this->postJson("/c/{$token}/payment")
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['key' => 'rzp_test_key', 'order_id' => 'order_1', 'amount' => 10000, 'currency' => 'MYR', 'name' => 'Palm Resort', 'callback_url' => url("/webhooks/curlec/stay/{$token}")]);

    $order = GatewayPayment::query()->sole();
    expect($order->reservation_unit_id)->toBe($unit->id)
        ->and($order->booking_hold_id)->toBeNull()
        ->and($order->amount)->toBe('100.00')
        ->and($order->status)->toBe(GatewayPaymentStatus::Created)
        ->and($gateway->orders)->toHaveCount(1)
        ->and($gateway->orders[0]['amount'])->toBe(10000)
        ->and($gateway->orders[0]['receipt'])->toStartWith('stay-'.$unit->id.'-');
});

it('gives the same open order again, so one amount is never two orders', function () {
    ['token' => $token, 'gateway' => $gateway] = conciergePaymentSetup();

    $first = $this->postJson("/c/{$token}/payment")->json('order_id');
    $second = $this->postJson("/c/{$token}/payment")->json('order_id');

    expect($second)->toBe($first)->and($gateway->orders)->toHaveCount(1);
});

it('refuses to start a payment when nothing is due, when Curlec is down and when the property has no online method', function () {
    ['token' => $token, 'unit' => $unit, 'property' => $property, 'gateway' => $gateway, 'online' => $online] = conciergePaymentSetup();

    $gateway->failing = true;
    $this->postJson("/c/{$token}/payment")->assertStatus(409)->assertJsonPath('message', 'Please try again later, or visit the front desk to pay.');
    expect(GatewayPayment::query()->count())->toBe(0);
    $gateway->failing = false;

    $online->delete();
    $this->postJson("/c/{$token}/payment")->assertStatus(409);

    $property->settings->forceFill(['security_deposit_amount' => '0.00'])->save();
    $this->postJson("/c/{$token}/payment")->assertStatus(409);
    expect($unit->refresh()->status->value)->toBe('confirmed')->and(GatewayPayment::query()->count())->toBe(0);
});

it('posts the payment on the unit folio once the guest confirms it with a good signature', function () {
    ['token' => $token, 'unit' => $unit] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    $body = ['razorpay_order_id' => $order, 'razorpay_payment_id' => 'pay_123', 'razorpay_signature' => conciergeSignature($order, 'pay_123')];

    $this->post("/c/{$token}/payment/confirm", $body)->assertRedirect("/c/{$token}");
    $this->post("/c/{$token}/payment/confirm", $body)->assertRedirect("/c/{$token}");

    $payment = Payment::query()->where('reference', 'pay_123')->sole();
    expect($payment->amount)->toBe('100.00')
        ->and($payment->purpose)->toBe(PaymentPurpose::Advance)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Paid)
        ->and(GatewayPayment::query()->sole()->gateway_payment_id)->toBe('pay_123');
    conciergeStep($token, 'check_in');
});

it('posts the payment when the bank sends the guest back by redirect, with no session or CSRF token', function () {
    ['token' => $token] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    $body = ['razorpay_order_id' => $order, 'razorpay_payment_id' => 'pay_fpx', 'razorpay_signature' => conciergeSignature($order, 'pay_fpx')];

    $this->post("/webhooks/curlec/stay/{$token}", $body)->assertRedirect("/c/{$token}")->assertStatus(303);
    expect(Payment::query()->where('reference', 'pay_fpx')->count())->toBe(1);

    $this->post("/webhooks/curlec/stay/{$token}", ['razorpay_order_id' => $order, 'error' => ['code' => 'BAD_REQUEST_ERROR']])->assertRedirect("/c/{$token}");
    expect(Payment::query()->count())->toBe(1);
});

it('catches up an order Curlec captured but never reported, instead of reopening it', function () {
    ['token' => $token, 'gateway' => $gateway] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    $gateway->captured[$order] = 'pay_lost';

    $this->postJson("/c/{$token}/payment")->assertStatus(409)->assertJsonPath('code', 'nothing_due');

    expect(Payment::query()->where('reference', 'pay_lost')->count())->toBe(1)
        ->and(GatewayPayment::query()->sole()->status)->toBe(GatewayPaymentStatus::Paid);
});

it('ignores a bad signature and an order of another stay', function () {
    ['token' => $token, 'property' => $property, 'unit' => $unit] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');

    $this->post("/c/{$token}/payment/confirm", ['razorpay_order_id' => $order, 'razorpay_payment_id' => 'pay_123', 'razorpay_signature' => 'forged'])->assertRedirect("/c/{$token}");

    $other = kioskStayFor($property, 'R-400', guest: ['full_name' => 'Ben Lee']);
    $foreign = GatewayPayment::factory()->create(['booking_hold_id' => null, 'reservation_unit_id' => $other['unit']->id, 'property_id' => $property->id, 'order_id' => 'order_foreign', 'amount' => '100.00']);
    $this->post("/c/{$token}/payment/confirm", ['razorpay_order_id' => 'order_foreign', 'razorpay_payment_id' => 'pay_9', 'razorpay_signature' => conciergeSignature('order_foreign', 'pay_9')])->assertRedirect("/c/{$token}");

    expect(Payment::query()->count())->toBe(0)
        ->and(GatewayPayment::query()->where('order_id', $order)->sole()->status)->toBe(GatewayPaymentStatus::Created)
        ->and($foreign->refresh()->status)->toBe(GatewayPaymentStatus::Created);
});

it('posts the payment from the webhook when the guest never came back to the page, and only once', function () {
    ['token' => $token] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');

    postCurlecWebhook(curlecOrderPaid($order, 'pay_77'))->assertOk();
    postCurlecWebhook(curlecOrderPaid($order, 'pay_77'), 'evt_2')->assertOk();

    expect(Payment::query()->where('reference', 'pay_77')->count())->toBe(1);
    conciergeStep($token, 'check_in');
});

it('lets the page and the webhook both report the same payment without posting it twice', function () {
    ['token' => $token] = conciergePaymentSetup();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');

    $this->post("/c/{$token}/payment/confirm", ['razorpay_order_id' => $order, 'razorpay_payment_id' => 'pay_55', 'razorpay_signature' => conciergeSignature($order, 'pay_55')]);
    postCurlecWebhook(curlecOrderPaid($order, 'pay_55'))->assertOk();

    expect(Payment::query()->where('reference', 'pay_55')->count())->toBe(1);
});

it('still posts booking engine payments the way it did', function () {
    $setup = curlecSetup();
    $hold = curlecHold($setup);
    $order = curlecOrder($hold);

    postCurlecWebhook(curlecOrderPaid($order->order_id, 'pay_hold'))->assertOk();

    expect($order->refresh()->status)->toBe(GatewayPaymentStatus::Paid)
        ->and($order->reservation_unit_id)->toBeNull();
});

/**
 * A quote of two Deluxe Double rooms on the breakfast plan (2 nights at 130), booked through its page, with a RM 100 deposit
 * a room, an Online payment method and the fake gateway. Each room owes 360.00.
 *
 * @return array{token: string, rooms: list<ReservationUnit>, gateway: FakeCurlecGateway}
 */
function conciergeTwoRoomQuoteBooked(): array
{
    config(['services.curlec.key_id' => 'rzp_test_key', 'services.curlec.key_secret' => CURLEC_KEY_SECRET, 'services.curlec.webhook_secret' => CURLEC_WEBHOOK_SECRET, 'services.curlec.account' => 'primary']);
    $setup = conciergeQuoteSetup();
    $property = $setup['property'];
    $property->settings->forceFill(['security_deposit_amount' => '100.00'])->save();
    Room::factory()->for($property)->create(['room_type_id' => $setup['type']->id, 'number' => '102']);
    $quote = ConciergeQuote::factory()
        ->has(ConciergeQuoteRoom::factory()->count(2)->sequence(['position' => 1, 'adults' => 2], ['position' => 2, 'adults' => 1])->state(['room_type_id' => $setup['type']->id, 'line_total' => '260.00']), 'rooms')
        ->create(['property_id' => $property->id, 'rate_plan_id' => $setup['breakfast']->id, 'arrival_date' => '2026-11-02', 'departure_date' => '2026-11-04', 'quoted_total' => '520.00']);
    $code = TransactionCode::factory()->for($property)->system(SystemTransactionCode::OnlinePayment)->create();
    PaymentMethod::factory()->create(['property_id' => $property->id, 'transaction_code_id' => $code->id, 'name' => 'Online', 'type' => PaymentMethodType::Online, 'requires_reference' => false]);
    $gateway = new FakeCurlecGateway;
    app()->instance(CurlecGateway::class, $gateway);

    $location = (string) bookQuote($property, $quote)->assertSessionHasNoErrors()->headers->get('Location');
    $rooms = ReservationUnit::query()->where('reservation_id', $quote->refresh()->reservation_id)->orderBy('id')->get()->all();

    return ['token' => basename($location), 'rooms' => $rooms, 'gateway' => $gateway];
}

it('asks for every room of a quote on the first room page, in one order', function () {
    ['token' => $token, 'rooms' => $rooms, 'gateway' => $gateway] = conciergeTwoRoomQuoteBooked();

    $this->get("/c/{$token}")->assertInertia(fn (Assert $page) => $page->where('stay.step', 'payment')->where('stay.shortfall', '720.00'));
    $this->postJson("/c/{$token}/payment")->assertOk()->assertJsonPath('amount', 72000);

    expect($rooms)->toHaveCount(2)
        ->and(GatewayPayment::query()->sole()->reservation_unit_id)->toBe($rooms[0]->id)
        ->and($gateway->orders)->toHaveCount(1);
});

it('posts one payment for a quote on each room folio, once, whichever way the news arrives', function () {
    ['token' => $token, 'rooms' => $rooms] = conciergeTwoRoomQuoteBooked();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    $body = ['razorpay_order_id' => $order, 'razorpay_payment_id' => 'pay_set', 'razorpay_signature' => conciergeSignature($order, 'pay_set')];

    $this->post("/c/{$token}/payment/confirm", $body)->assertRedirect("/c/{$token}");
    $this->post("/c/{$token}/payment/confirm", $body)->assertRedirect("/c/{$token}");
    postCurlecWebhook(curlecOrderPaid($order, 'pay_set'))->assertOk();

    $payments = Payment::query()->where('reference', 'pay_set')->orderBy('id')->get();
    expect($payments)->toHaveCount(2)
        ->and($payments->map(fn (Payment $payment): array => [$payment->folio->reservation_unit_id, $payment->amount, $payment->purpose])->all())
        ->toBe([[$rooms[0]->id, '360.00', PaymentPurpose::Advance], [$rooms[1]->id, '360.00', PaymentPurpose::Advance]])
        ->and(app(ConciergeQuoteStays::class)->shortfall($rooms[0]))->toBe('0.00');
});

it('puts what a room no longer owes on the first room, so the folios add up to the order', function () {
    ['token' => $token, 'rooms' => $rooms] = conciergeTwoRoomQuoteBooked();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    $settings = $rooms[0]->property->settings;
    $settings->forceFill(['security_deposit_amount' => '0.00'])->save();

    postCurlecWebhook(curlecOrderPaid($order, 'pay_change'))->assertOk();

    expect(Payment::query()->where('reference', 'pay_change')->orderBy('id')->get()->map(fn (Payment $payment): array => [$payment->folio->reservation_unit_id, $payment->amount])->all())
        ->toBe([[$rooms[0]->id, '460.00'], [$rooms[1]->id, '260.00']]);
});

it('refunds one room part of a quote payment on its own', function () {
    ['token' => $token, 'rooms' => $rooms, 'gateway' => $gateway] = conciergeTwoRoomQuoteBooked();
    $order = $this->postJson("/c/{$token}/payment")->json('order_id');
    postCurlecWebhook(curlecOrderPaid($order, 'pay_part'))->assertOk();
    $secondRoom = Payment::query()->where('reference', 'pay_part')->whereHas('folio', fn ($folios) => $folios->where('reservation_unit_id', $rooms[1]->id))->sole();

    $result = app(RequestOnlineRefund::class)(null, GatewayPayment::query()->sole(), [['payment' => $secondRoom, 'amount' => '360.00']], '360.00', 'room-2-refund');

    expect($result->refusal)->toBeNull()
        ->and(GatewayRefund::query()->sole()->amount)->toBe('360.00')
        ->and(GatewayRefund::query()->sole()->status)->toBe(GatewayRefundStatus::Pending);
});
