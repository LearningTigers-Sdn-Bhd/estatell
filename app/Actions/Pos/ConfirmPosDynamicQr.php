<?php

namespace App\Actions\Pos;

use App\Enums\PaymentMode;
use App\Enums\PosDynamicQrStatus;
use App\Enums\PosReconciliationStatus;
use App\Enums\PosTenderType;
use App\Models\PosDynamicQr;
use App\Models\PosOrderPayment;
use Illuminate\Support\Facades\DB;

/**
 * Confirms a dynamic DuitNow QR payment from a verified Curlec webhook (`qr_code.credited`). Marks the QR paid,
 * upgrades any pending DuitNow payment row on the order to Verified, and bumps the register's CFD version.
 */
class ConfirmPosDynamicQr
{
    public function __construct(
        private BumpCfdVersion $bumpCfdVersion,
        private AlertUnappliedPosPayments $alertUnapplied,
    ) {}

    public function __invoke(PaymentMode $mode, string $providerQrId, ?string $gatewayPaymentId = null): bool
    {
        $registerId = DB::transaction(function () use ($mode, $providerQrId, $gatewayPaymentId): ?int {
            $qr = PosDynamicQr::query()
                ->where('payment_mode', $mode->value)
                ->where('provider_qr_id', $providerQrId)
                ->lockForUpdate()
                ->first();

            if ($qr === null) {
                return null;
            }

            if (in_array($qr->status, [PosDynamicQrStatus::Paid, PosDynamicQrStatus::Resolved], true)) {
                return $qr->pos_register_id;
            }

            $qr->forceFill([
                'status' => PosDynamicQrStatus::Paid,
                'gateway_payment_id' => $gatewayPaymentId !== null && $gatewayPaymentId !== '' ? $gatewayPaymentId : $qr->gateway_payment_id,
                'paid_at' => now(),
            ])->save();

            // If the cashier already settled the check as pending verification, upgrade the matching payment row now.
            $pendingPayment = PosOrderPayment::query()
                ->where('pos_order_id', $qr->pos_order_id)
                ->where('tender_type', PosTenderType::DuitNowQr->value)
                ->where('reconciliation_status', PosReconciliationStatus::PendingVerification->value)
                ->where('amount', $qr->amount)
                ->first();

            if ($pendingPayment !== null) {
                $pendingPayment->forceFill([
                    'reconciliation_status' => PosReconciliationStatus::Verified,
                    'reference' => $pendingPayment->reference ?: ($qr->gateway_payment_id ?? $qr->provider_qr_id),
                ])->save();
            }

            activity()->performedOn($qr)->event('pos.dynamic_qr_paid')
                ->withProperties([
                    'property_id' => $qr->property_id,
                    'pos_order_id' => $qr->pos_order_id,
                    'provider_qr_id' => $qr->provider_qr_id,
                    'gateway_payment_id' => $qr->gateway_payment_id,
                    'amount' => $qr->amount,
                ])
                ->log('POS dynamic DuitNow QR paid');

            // The check may have closed another way before the money arrived.
            ($this->alertUnapplied)($qr->order, 'duitnow', $qr->id);

            return $qr->pos_register_id;
        });

        if ($registerId !== null) {
            ($this->bumpCfdVersion)($registerId);
        }

        return true;
    }
}
