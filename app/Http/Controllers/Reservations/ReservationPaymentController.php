<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\Packages\RefundTripPayment;
use App\Actions\Packages\TripRefundResult;
use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\RefundFolioCredit;
use App\Actions\Payments\RefundHeldPayment;
use App\Actions\Payments\RetryOnlineRefund;
use App\Actions\Payments\VoidPayment;
use App\Data\Payments\PaymentQuoteData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\QuotePaymentRequest;
use App\Http\Requests\Payments\QuoteRefundRequest;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\StoreRefundRequest;
use App\Http\Requests\Payments\StoreVoidRequest;
use App\Models\Folio;
use App\Models\GatewayRefund;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Packages\TripPaymentRefunds;
use App\Services\Packages\TripPaymentRefusals;
use App\Services\Packages\TripPostingKeys;
use App\Services\Payments\PaymentQuote;
use App\Services\Payments\PaymentReceipt;
use App\Services\Payments\PaymentRefusals;
use App\Services\Property\PrintedPdf;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * Record payment and Refund on the folio tab. See docs/14-payments/01-payments-and-refunds.md.
 */
class ReservationPaymentController extends Controller
{
    /**
     * Quote a payment: the surcharge, its tax and the total to collect. It writes nothing. A refused quote (an invalid
     * amount, a tax that cannot be calculated) still answers 200 with its message. A method of another property is a 404.
     */
    public function quote(QuotePaymentRequest $request, Property $property, Reservation $reservation, PaymentQuote $paymentQuote, PaymentRefusals $refusals): JsonResponse
    {
        $method = PaymentMethod::query()->where('property_id', $property->id)->with('surchargeChargeItem.transactionCode')->findOrFail($request->integer('payment_method_id'));
        $result = $paymentQuote->quote($reservation, $method, $request->string('amount')->toString());

        return response()->json(PaymentQuoteData::fromResult($result, $result->isRefused() ? $refusals->message((string) $result->refusal) : null));
    }

    /**
     * Record a payment on a folio. A refusal goes back to the Dialog as an error on the matching field.
     */
    public function storeForFolio(StorePaymentRequest $request, Property $property, Reservation $reservation, Folio $folio, RecordPayment $recordPayment, PaymentRefusals $refusals): RedirectResponse
    {
        $result = $recordPayment($request->user(), $reservation, $folio, null, $request->toPaymentData());

        return $this->recorded($result, $refusals, $property, $reservation, $folio->id);
    }

    /**
     * Record a payment on a unit with no folio yet (a "not started" entry). The payment creates the unit's folio, so
     * the redirect opens that folio.
     */
    public function storeForUnit(StorePaymentRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, RecordPayment $recordPayment, PaymentRefusals $refusals): RedirectResponse
    {
        $result = $recordPayment($request->user(), $reservation, null, $unit, $request->toPaymentData());
        $folio = $result->payment?->folio;

        return $this->recorded($result, $refusals, $property, $reservation, $folio?->reservation_id === $reservation->id ? $folio->id : null);
    }

    /**
     * Refund part or all of a payment, or of the whole trip payment it is a share of. A refusal goes back to the form as an
     * error.
     */
    public function refund(StoreRefundRequest $request, Property $property, Reservation $reservation, Folio $folio, Payment $payment, RefundHeldPayment $refundHeldPayment, RefundTripPayment $refundTripPayment, PaymentRefusals $refusals): RedirectResponse
    {
        if ($payment->trip_id !== null && $request->coversWholeTrip()) {
            $result = $refundTripPayment($request->user(), $property, $payment, $request->string('amount')->toString(), $request->reference(), $request->string('idempotency_key')->toString(), $request->methodId(), $request->reason(), $request->notes());

            if (isset($result->refunds[0]) && app(TripPostingKeys::class)->isForOneStay($result->refunds[0], $request->string('idempotency_key')->toString())) {
                return $this->alreadyPosted($this->page($property, $reservation, $folio->id), __('This refund of :amount was already recorded for this stay only. Nothing was added.', ['amount' => $result->refunds[0]->amount]));
            }

            return $this->tripRefunded($result, $this->page($property, $reservation, $folio->id), __('Refund of :amount recorded across the trip.'));
        }

        $result = $refundHeldPayment($request->user(), $payment, $request->string('amount')->toString(), $request->reference(), $request->string('idempotency_key')->toString(), methodId: $request->methodId(), reason: $request->reason(), notes: $request->notes());
        $page = $this->page($property, $reservation, $folio->id);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->errors((string) $result->refusal));
        }

        if ($payment->trip_id !== null && $result->payment !== null && ! app(TripPostingKeys::class)->isForOneStay($result->payment, $request->string('idempotency_key')->toString())) {
            return $this->alreadyPosted($page, __('This refund was already recorded for the whole trip. Nothing was added.'));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $result->payment === null
            ? __('Refund of :amount sent to Curlec. It posts on the folio when Curlec confirms it.', ['amount' => $request->string('amount')->toString()])
            : __('Refund of :amount recorded.', ['amount' => $result->payment->amount])]);

        return back(fallback: $page);
    }

    /**
     * Quote a refund of the whole trip payment: the part of each share. It writes nothing. A refused quote still answers 200
     * with its message. A payment that is not a share of a trip payment is a 404.
     */
    public function quoteTripRefund(QuoteRefundRequest $request, Property $property, Reservation $reservation, Folio $folio, Payment $payment, TripPaymentRefunds $tripPaymentRefunds): JsonResponse
    {
        abort_if($payment->trip_id === null || $payment->refund_of_id !== null, 404);

        return response()->json($tripPaymentRefunds->quote($request->user(), $property, $payment, $request->string('amount')->toString(), $request->methodId()));
    }

    /**
     * Void a payment taken today by mistake: all of it goes back to its own method. A share of a trip payment voids the
     * whole payment, because it has one receipt. A refusal goes back as an error.
     */
    public function void(StoreVoidRequest $request, Property $property, Reservation $reservation, Folio $folio, Payment $payment, VoidPayment $voidPayment, RefundTripPayment $refundTripPayment, PaymentRefusals $refusals): RedirectResponse
    {
        if ($payment->trip_id !== null) {
            $result = $refundTripPayment->void($request->user(), $property, $payment, $request->string('idempotency_key')->toString(), $request->notes());

            return $this->tripRefunded($result, $this->page($property, $reservation, $folio->id), __('Trip payment of :amount voided.'));
        }

        $result = $voidPayment($request->user(), $payment, $request->string('idempotency_key')->toString(), $request->notes());
        $page = $this->page($property, $reservation, $folio->id);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->errors((string) $result->refusal));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Payment of :amount voided.', ['amount' => $result->payment?->amount])]);

        return back(fallback: $page);
    }

    /**
     * Give a folio's credit back from its payments, without a check-out.
     */
    public function refundCredit(StoreRefundRequest $request, Property $property, Reservation $reservation, Folio $folio, RefundFolioCredit $refundFolioCredit, PaymentRefusals $refusals): RedirectResponse
    {
        $result = $refundFolioCredit($request->user(), $folio, $request->string('amount')->toString(), $request->methodId(), $request->reason(), $request->string('idempotency_key')->toString());
        $page = $this->page($property, $reservation, $folio->id);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->errors((string) $result->refusal));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $result->payment === null
            ? __('Refund of :amount sent to Curlec. It posts on the folio when Curlec confirms it.', ['amount' => $request->string('amount')->toString()])
            : __('Refund of :amount recorded.', ['amount' => $request->string('amount')->toString()])]);

        return back(fallback: $page);
    }

    /**
     * Ask Curlec again for a refund that failed. A refund of another property or folio is a 404.
     */
    public function retryOnlineRefund(Request $request, Property $property, Reservation $reservation, Folio $folio, int $gatewayRefund, RetryOnlineRefund $retryOnlineRefund, PaymentRefusals $refusals): RedirectResponse
    {
        $refund = GatewayRefund::query()
            ->where('property_id', $property->id)
            ->whereHas('parts.payment', fn ($query) => $query->where('folio_id', $folio->id))
            ->findOrFail($gatewayRefund);
        $result = $retryOnlineRefund($request->user(), $refund);
        $page = $this->page($property, $reservation, $folio->id);

        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors($refusals->errors((string) $result->refusal));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Refund of :amount sent to Curlec again.', ['amount' => $refund->amount])]);

        return back(fallback: $page);
    }

    /**
     * The receipt of a payment as an A4 PDF, shown inline so staff can print or save it. It is rendered on demand and
     * not stored. Font subsetting keeps the file small (about 20 KB instead of 850 KB). A refund and an Old system payment have no receipt (404).
     */
    public function receipt(Property $property, Reservation $reservation, Folio $folio, Payment $payment, PaymentReceipt $paymentReceipt, PrintedPdf $printedPdf): Response
    {
        abort_if($payment->refund_of_id !== null || $payment->receipt_number === null, 404);

        $receipt = $paymentReceipt->forPayment($payment);

        return $printedPdf->make($receipt->issuer, 'pdf.receipt', ['receipt' => $receipt])
            ->stream('receipt-'.$receipt->receiptNumber.'.pdf');
    }

    /**
     * The form was sent again with the other choice (whole trip or this stay), and the first one had posted.
     */
    private function alreadyPosted(string $page, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'warning', 'message' => $message]);

        return back(fallback: $page);
    }

    private function tripRefunded(TripRefundResult $result, string $page, string $message): RedirectResponse
    {
        if ($result->isRefused()) {
            return back(fallback: $page)->withErrors(app(TripPaymentRefusals::class)->errors((string) $result->refusal, $result->lodgeName));
        }

        $amount = BigDecimal::sum(BigDecimal::zero(), ...array_map(fn (Payment $refund): string => $refund->amount, $result->refunds));
        Inertia::flash('toast', ['type' => 'success', 'message' => str_replace(':amount', (string) $amount->toScale(2), $message)]);

        return back(fallback: $page);
    }

    private function recorded(PaymentResult $result, PaymentRefusals $refusals, Property $property, Reservation $reservation, ?int $folioId): RedirectResponse
    {
        if ($result->isRefused()) {
            return back(fallback: route('reservations.folio', ['property' => $property, 'reservation' => $reservation]))->withErrors($refusals->errors((string) $result->refusal));
        }

        $payment = $result->payment;
        $receipt = $payment?->receipt_number;

        // The form was first sent for the whole trip: this stay's own payments never have a trip.
        if ($payment?->trip_id !== null) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => __('This payment was already recorded for the whole trip. Receipt :receipt. Nothing was added.', ['receipt' => $receipt])]);

            return redirect()->to($this->page($property, $reservation, $folioId));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $receipt === null
            ? __('Payment of :amount recorded.', ['amount' => $payment?->amount])
            : __('Payment of :amount recorded. Receipt :receipt.', ['amount' => $payment->amount, 'receipt' => $receipt])]);

        return redirect()->to($this->page($property, $reservation, $folioId));
    }

    private function page(Property $property, Reservation $reservation, ?int $folioId): string
    {
        return route('reservations.folio', ['property' => $property, 'reservation' => $reservation, 'folio' => $folioId]);
    }
}
