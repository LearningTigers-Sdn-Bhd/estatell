<?php

use App\Actions\Pos\SettlePosOrder;
use App\Data\Pos\PosTenderInputData;
use App\Enums\PosTenderType;
use App\Models\Property;
use App\Notifications\PosDigitalReceipt;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../Support/PosOrderSetup.php';

it('emails a digital receipt for a settled check from both the register and finance routes', function () {
    Notification::fake();
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak'], 2);

    $settled = app(SettlePosOrder::class)(
        $s['manager'],
        $s['property'],
        $order->refresh(),
        [new PosTenderInputData(PosTenderType::Cash, (string) $order->grand_total, tenderedAmount: '300.00')],
    );
    expect($settled->isRefused())->toBeFalse();

    $this->actingAs($s['manager'])
        ->post(route('pos.orders.email-receipt', [$s['property']->code, $order->id]), ['email' => 'guest@example.com'])
        ->assertRedirect();

    $this->actingAs($s['manager'])
        ->post(route('finance.pos-orders.email-receipt', [$s['property']->code, $order->id]), ['email' => 'finance-copy@example.com'])
        ->assertRedirect();

    Notification::assertSentTo(
        new AnonymousNotifiable,
        PosDigitalReceipt::class,
        fn (PosDigitalReceipt $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'guest@example.com'
            && $mail->orderNumber === $order->refresh()->order_number
            && count($mail->lines) === 1,
    );

    Notification::assertSentTo(
        new AnonymousNotifiable,
        PosDigitalReceipt::class,
        fn (PosDigitalReceipt $mail, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'finance-copy@example.com',
    );
});

it('refuses emailing a receipt for an open order and blocks cross-property access', function () {
    Notification::fake();
    $s = posOrderSetup();
    $order = posNewOrder($s);
    posAddLine($s, $order, $s['steak']);

    $this->actingAs($s['manager'])
        ->post(route('pos.orders.email-receipt', [$s['property']->code, $order->id]), ['email' => 'guest@example.com'])
        ->assertRedirect();

    Notification::assertNothingSent();

    $otherProperty = Property::factory()->create();
    $this->actingAs($s['manager'])
        ->post(route('finance.pos-orders.email-receipt', [$otherProperty->code, $order->id]), ['email' => 'guest@example.com'])
        ->assertNotFound();
});
