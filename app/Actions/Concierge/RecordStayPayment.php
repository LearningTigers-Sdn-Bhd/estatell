<?php

namespace App\Actions\Concierge;

use App\Actions\Payments\RecordPayment;
use App\Data\Payments\NewPaymentData;
use App\Enums\GatewayPaymentStatus;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentPurpose;
use App\Enums\UnitStatus;
use App\Models\FolioLine;
use App\Models\GatewayPayment;
use App\Models\PaymentMethod;
use App\Models\ReservationUnit;
use App\Services\Concierge\ConciergeQuoteStays;
use App\Services\FrontDesk\SelfCheckInPayment;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class RecordStayPayment
{
    public function __construct(private RecordPayment $recordPayment, private ConciergeQuoteStays $quotes, private SelfCheckInPayment $payment) {}

    /**
     * Post a paid stay order on the unit folio with the Online method: an Advance before check-in, a Settlement once the
     * guest is checked in. A quote with several rooms pays them all from the first room's page, so its Advance is split
     * with one payment on each room's folio (see `parts`). Both ways the news arrives call it:
     * the guest's own page after checkout (signature checked by `ConfirmStayPayment`) and Curlec's `order.paid` webhook,
     * so it is safe to repeat: each folio line has the key `online:{order}:{unit}` and a second call posts nothing more.
     * Returns false, posting nothing, for an order that is not a stay order, for another payment id than the one the order
     * was paid with, and when any part could not be posted (no Online method, a unit closed or cancelled); the order is
     * still marked Paid. The caller decides who is told. See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
     */
    public function __invoke(GatewayPayment $payment, string $gatewayPaymentId): bool
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId): bool {
            $locked = GatewayPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->reservation_unit_id === null || $gatewayPaymentId === '') {
                return false;
            }

            if ($locked->gateway_payment_id !== null && $locked->gateway_payment_id !== $gatewayPaymentId) {
                return false;
            }

            if ($locked->status->canTransitionTo(GatewayPaymentStatus::Paid)) {
                $locked->forceFill(['status' => GatewayPaymentStatus::Paid, 'gateway_payment_id' => $gatewayPaymentId])->save();
            }

            if ($locked->status !== GatewayPaymentStatus::Paid) {
                return false;
            }

            $unit = ReservationUnit::query()->where('property_id', $locked->property_id)->find($locked->reservation_unit_id);
            $method = PaymentMethod::query()->where('property_id', $locked->property_id)->where('type', PaymentMethodType::Online)->first();

            if ($unit === null || $method === null) {
                return false;
            }

            $purpose = $unit->status === UnitStatus::CheckedIn ? PaymentPurpose::Settlement : PaymentPurpose::Advance;
            $reservation = $unit->reservation()->firstOrFail();
            $parts = $this->parts($locked, $unit, $purpose);

            try {
                // A savepoint: a refused part takes back the parts before it, and the order stays Paid.
                DB::transaction(function () use ($parts, $locked, $reservation, $method, $purpose, $gatewayPaymentId): void {
                    foreach ($parts as $part) {
                        $key = "online:{$locked->order_id}:{$part['unit']->id}";
                        $result = ($this->recordPayment)(null, $reservation, null, $part['unit'], new NewPaymentData(
                            paymentMethodId: $method->id,
                            purpose: $purpose,
                            amount: $part['amount'],
                            reference: $gatewayPaymentId,
                            idempotencyKey: $key,
                            lineKey: $key,
                            allowOnline: true,
                        ));

                        if ($result->isRefused()) {
                            throw new StayPaymentNotPosted;
                        }
                    }
                });
            } catch (StayPaymentNotPosted) {
                return false;
            }

            return true;
        });
    }

    /**
     * How the order is split over the rooms. An Advance of a quote with several rooms gives every other room what it still
     * owes of its whole stay, and the rest to the order's room, so a bill changed since the order lands there. Anything else
     * posts the whole order on its room. Worked out before anything is posted, and not at all once the order has a line, so a
     * repeat posts the same keys and nothing more.
     *
     * @return non-empty-list<array{unit: ReservationUnit, amount: string}>
     */
    private function parts(GatewayPayment $order, ReservationUnit $unit, PaymentPurpose $purpose): array
    {
        $posted = FolioLine::query()->where('idempotency_key', 'like', 'online:'.addcslashes($order->order_id, '\\%_').':%')
            ->whereHas('folio', fn ($folios) => $folios->where('property_id', $order->property_id))->exists();

        if ($posted || $purpose !== PaymentPurpose::Advance) {
            return [['unit' => $unit, 'amount' => $order->amount]];
        }

        $left = BigDecimal::of($order->amount);
        $others = [];

        foreach ($this->quotes->rooms($unit) as $room) {
            if ($room->id === $unit->id) {
                continue;
            }

            $part = BigDecimal::min(BigDecimal::of($this->payment->shortfall($room, wholeStay: true)), $left);

            if ($part->isPositive()) {
                $others[] = ['unit' => $room, 'amount' => (string) $part->toScale(2)];
                $left = $left->minus($part);
            }
        }

        return [['unit' => $unit, 'amount' => (string) $left->toScale(2)], ...$others];
    }
}
