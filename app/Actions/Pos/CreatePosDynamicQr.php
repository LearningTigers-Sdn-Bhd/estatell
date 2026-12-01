<?php

namespace App\Actions\Pos;

use App\Enums\PaymentMode;
use App\Enums\PosDynamicQrStatus;
use App\Enums\PosOrderStatus;
use App\Features\Pos;
use App\Models\PosDynamicQr;
use App\Models\PosOrder;
use App\Models\PosRegister;
use App\Models\Property;
use App\Models\User;
use App\Services\Payments\CurlecGateway;
use App\Services\Payments\CurlecRequestFailed;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Generates an exact-amount single-use dynamic DuitNow QR code via Curlec for an open POS order. Calls the gateway
 * outside any database lock, cancels any earlier pending QR for the same order, persists the new QR row, activates
 * checkout mode on the register's customer-facing display, and bumps the CFD version so the guest sees the QR immediately.
 */
class CreatePosDynamicQr
{
    public const int TTL_MINUTES = 15;

    public function __construct(
        private CurlecGateway $gateway,
        private BumpCfdVersion $bumpCfdVersion,
    ) {}

    public function __invoke(User $actor, Property $property, PosOrder $order, ?string $amount = null): PosActionResult
    {
        if (! Feature::for($property)->active(Pos::class)) {
            return PosActionResult::refused('pos_disabled');
        }

        $order->loadMissing(['outlet', 'shift']);
        $property->loadMissing('settings');

        if ($order->property_id !== $property->id || $order->status !== PosOrderStatus::Open) {
            return PosActionResult::refused('order_invalid');
        }

        if (! $order->outlet->dynamic_duitnow_enabled) {
            return PosActionResult::refused('dynamic_duitnow_disabled');
        }

        $targetAmount = $amount === null || trim($amount) === '' ? $order->grand_total : trim($amount);

        if (preg_match('/^\d{1,10}(\.\d{1,2})?$/', $targetAmount) !== 1) {
            return PosActionResult::refused('amount_invalid');
        }

        $decimal = BigDecimal::of($targetAmount)->toScale(2);
        $grandTotal = BigDecimal::of($order->grand_total)->toScale(2);

        if (! $decimal->isPositive() || $decimal->isGreaterThan($grandTotal)) {
            return PosActionResult::refused('amount_invalid');
        }

        $mode = $property->settings->concierge_test_payments_enabled ? PaymentMode::Test : PaymentMode::Live;

        if (! $this->gateway->isConfigured($mode)) {
            return PosActionResult::refused('curlec_not_configured');
        }

        $currency = $property->settings->currency->getCurrencyCode();
        $closeBy = CarbonImmutable::now()->addMinutes(self::TTL_MINUTES);

        // Close any active pending QRs on this order outside the write transaction.
        $existingPending = PosDynamicQr::query()
            ->where('pos_order_id', $order->id)
            ->where('status', PosDynamicQrStatus::Pending->value)
            ->get();

        foreach ($existingPending as $previous) {
            $this->gateway->closeDynamicQr($previous->payment_mode, $previous->provider_qr_id);
        }

        try {
            $created = $this->gateway->createDynamicQr(
                $mode,
                Money::of($decimal->__toString(), $currency)->getMinorAmount()->toInt(),
                $order->outlet->name,
                'POS check #'.$order->id.' at '.$order->outlet->name,
                $closeBy,
                [
                    'property_id' => (string) $property->id,
                    'pos_order_id' => (string) $order->id,
                ],
            );
        } catch (CurlecRequestFailed $failed) {
            report($failed);

            return PosActionResult::refused('gateway_unavailable');
        }

        $registerId = $order->shift?->pos_register_id;

        $qr = DB::transaction(function () use ($actor, $property, $order, $registerId, $mode, $decimal, $currency, $created, $closeBy): PosDynamicQr {
            PosDynamicQr::query()
                ->where('pos_order_id', $order->id)
                ->where('status', PosDynamicQrStatus::Pending->value)
                ->update(['status' => PosDynamicQrStatus::Cancelled->value]);

            $qr = new PosDynamicQr;
            $qr->property_id = $property->id;
            $qr->pos_outlet_id = $order->pos_outlet_id;
            $qr->pos_order_id = $order->id;
            $qr->pos_register_id = $registerId;
            $qr->payment_mode = $mode;
            $qr->provider = 'curlec';
            $qr->provider_qr_id = $created['id'];
            $qr->amount = $decimal->__toString();
            $qr->currency = $currency;
            $qr->qr_payload = $created['qr_payload'];
            $qr->qr_image_url = $created['qr_image_url'];
            $qr->status = PosDynamicQrStatus::Pending;
            $qr->expires_at = $closeBy;
            $qr->raw_response = $created['raw'];
            $qr->save();

            if ($registerId !== null) {
                PosRegister::query()->whereKey($registerId)->update([
                    'active_pos_order_id' => $order->id,
                    'active_order_updated_at' => now(),
                    'cfd_checkout_active' => true,
                ]);
            }

            activity()->performedOn($qr)->causedBy($actor)->event('pos.dynamic_qr_created')
                ->withProperties([
                    'property_id' => $property->id,
                    'pos_order_id' => $order->id,
                    'provider_qr_id' => $qr->provider_qr_id,
                    'amount' => $qr->amount,
                ])
                ->log('POS dynamic DuitNow QR created');

            return $qr;
        });

        if ($registerId !== null) {
            ($this->bumpCfdVersion)($registerId);
        }

        return PosActionResult::saved($qr);
    }
}
