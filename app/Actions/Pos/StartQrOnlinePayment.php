<?php

namespace App\Actions\Pos;

use App\Enums\PaymentMode;
use App\Enums\PosOnlinePaymentStatus;
use App\Enums\PosOrderStatus;
use App\Enums\PosQrSessionKind;
use App\Enums\PosShiftStatus;
use App\Features\Pos;
use App\Models\PosOnlinePayment;
use App\Models\PosOutlet;
use App\Models\PosQrSession;
use App\Services\Payments\CurlecGateway;
use App\Services\Payments\CurlecRequestFailed;
use App\Services\Pos\QrCheckSummary;
use App\Services\Pos\QrSessionState;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

/**
 * Starts a Curlec online checkout session for a guest paying their open Table QR or Room QR check (Pay-at-Table /
 * QR Order & Pay). Calls Curlec outside any database lock, records a pending `PosOnlinePayment`, and returns the
 * checkout payload for Razorpay/Curlec JS Checkout (FPX, DuitNow QR, Card, Touch 'n Go, GrabPay, Boost).
 */
class StartQrOnlinePayment
{
    public function __construct(
        private QrSessionState $state,
        private QrCheckSummary $checkSummary,
        private CurlecGateway $gateway,
    ) {}

    public function __invoke(PosQrSession $session, ?PosOutlet $outlet = null, ?string $tipAmount = null): PosActionResult
    {
        $session->loadMissing(['property.settings', 'outlet']);
        $property = $session->property;

        if (! Feature::for($property)->active(Pos::class)) {
            return PosActionResult::refused('pos_disabled');
        }

        $status = ($this->state)($session);

        if ($status !== QrSessionState::ACTIVE) {
            return PosActionResult::refused('qr_'.$status);
        }

        $targetOutlet = $session->kind === PosQrSessionKind::Table ? $session->outlet : $outlet;

        if ($targetOutlet === null || $targetOutlet->property_id !== $property->id || ! $targetOutlet->pos_enabled) {
            return PosActionResult::refused('outlet_invalid');
        }

        if (! $targetOutlet->qr_online_payment_enabled) {
            return PosActionResult::refused('qr_online_payment_disabled');
        }

        $order = $this->checkSummary->openOrderFor($session, $targetOutlet);

        if ($order === null || $order->status !== PosOrderStatus::Open) {
            return PosActionResult::refused('order_not_settleable');
        }

        $shift = $order->shift;

        if ($shift === null || $shift->status !== PosShiftStatus::Open) {
            return PosActionResult::refused('shift_not_open');
        }

        $billTotal = BigDecimal::of($order->grand_total)->toScale(2, RoundingMode::HalfUp);

        if (! $billTotal->isPositive()) {
            return PosActionResult::refused('order_not_settleable');
        }

        $tip = BigDecimal::zero()->toScale(2);

        if ($targetOutlet->tipping_enabled && $tipAmount !== null && trim($tipAmount) !== '') {
            if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', trim($tipAmount)) !== 1) {
                return PosActionResult::refused('tip_invalid');
            }

            $tip = BigDecimal::of(trim($tipAmount))->toScale(2, RoundingMode::HalfUp);
        }

        $mode = $property->settings->concierge_test_payments_enabled ? PaymentMode::Test : PaymentMode::Live;

        if (! $this->gateway->isConfigured($mode)) {
            return PosActionResult::refused('curlec_not_configured');
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $chargeTotal = $billTotal->plus($tip)->toScale(2, RoundingMode::HalfUp);

        try {
            $gatewayOrderId = $this->gateway->createOrder(
                $mode,
                Money::of($chargeTotal->__toString(), $currency)->getMinorAmount()->toInt(),
                $currency,
                'pos-'.$order->id.'-'.Str::lower(Str::random(6)),
                'pos-order-'.$order->id,
            );
        } catch (CurlecRequestFailed $failed) {
            report($failed);

            return PosActionResult::refused('gateway_unavailable');
        }

        $onlinePayment = DB::transaction(function () use ($property, $targetOutlet, $order, $session, $mode, $gatewayOrderId, $billTotal, $tip, $currency): PosOnlinePayment {
            $row = new PosOnlinePayment;
            $row->property_id = $property->id;
            $row->pos_outlet_id = $targetOutlet->id;
            $row->pos_order_id = $order->id;
            $row->pos_qr_session_id = $session->id;
            $row->payment_mode = $mode;
            $row->provider = 'curlec';
            $row->gateway_order_id = $gatewayOrderId;
            $row->amount = $billTotal->__toString();
            $row->tip_amount = $tip->__toString();
            $row->currency = $currency;
            $row->status = PosOnlinePaymentStatus::Pending;
            $row->save();

            return $row;
        });

        return PosActionResult::saved($onlinePayment);
    }
}
