<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\CompleteQrOnlinePayment;
use App\Actions\Pos\StartQrOnlinePayment;
use App\Enums\PosQrSessionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\StartQrPaymentRequest;
use App\Http\Requests\Pos\VerifyQrPaymentRequest;
use App\Models\PosOnlinePayment;
use App\Models\PosOutlet;
use App\Models\PosQrSession;
use App\Services\Payments\CurlecGateway;
use App\Services\Pos\PosRefusalMessages;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Guest online self-payment (Pay-at-Table & Room QR Order-and-Pay) via Curlec Checkout.
 */
class QrPaymentController extends Controller
{
    public function startTable(StartQrPaymentRequest $request, string $token, StartQrOnlinePayment $start, CurlecGateway $gateway): JsonResponse
    {
        $session = PosQrSession::query()
            ->where('token', $token)
            ->where('kind', PosQrSessionKind::Table->value)
            ->with(['property.settings', 'outlet', 'table'])
            ->firstOrFail();

        return $this->start($session, null, $request->validated('tip_amount'), route('qr.table.pay.verify', ['token' => $token]), $start, $gateway);
    }

    public function verifyTable(VerifyQrPaymentRequest $request, string $token, CompleteQrOnlinePayment $complete, CurlecGateway $gateway): RedirectResponse
    {
        $session = PosQrSession::query()
            ->where('token', $token)
            ->where('kind', PosQrSessionKind::Table->value)
            ->with('property')
            ->firstOrFail();

        $this->verify($request, $session, $complete, $gateway);

        return to_route('qr.table.show', ['token' => $token]);
    }

    public function startRoom(StartQrPaymentRequest $request, string $token, StartQrOnlinePayment $start, CurlecGateway $gateway): JsonResponse
    {
        if ($request->session()->get('pos_qr_room.'.hash('sha256', $token)) !== true) {
            return response()->json(['message' => __('Verify your room stay first.')], 403);
        }

        $session = PosQrSession::query()
            ->where('token', $token)
            ->where('kind', PosQrSessionKind::Room->value)
            ->with(['property.settings', 'reservationUnit'])
            ->firstOrFail();

        $outlet = PosOutlet::query()
            ->where('property_id', $session->property_id)
            ->where('pos_enabled', true)
            ->find((int) $request->validated('outlet_id'));

        return $this->start($session, $outlet, $request->validated('tip_amount'), route('qr.room.pay.verify', ['token' => $token, 'outlet' => $outlet?->id]), $start, $gateway);
    }

    public function verifyRoom(VerifyQrPaymentRequest $request, string $token, CompleteQrOnlinePayment $complete, CurlecGateway $gateway): RedirectResponse
    {
        $session = PosQrSession::query()
            ->where('token', $token)
            ->where('kind', PosQrSessionKind::Room->value)
            ->with('property')
            ->firstOrFail();

        $this->verify($request, $session, $complete, $gateway);

        return to_route('qr.room.show', array_filter(['token' => $token, 'outlet' => $request->query('outlet')]));
    }

    private function start(
        PosQrSession $session,
        ?PosOutlet $outlet,
        mixed $tipAmount,
        string $callbackUrl,
        StartQrOnlinePayment $start,
        CurlecGateway $gateway,
    ): JsonResponse {
        $result = $start($session, $outlet, is_string($tipAmount) ? $tipAmount : null);

        if ($result->isRefused() || ! $result->model instanceof PosOnlinePayment) {
            return response()->json([
                'code' => $result->refusal,
                'message' => PosRefusalMessages::message((string) $result->refusal),
            ], 422);
        }

        $payment = $result->model;
        $total = BigDecimal::of($payment->amount)->plus($payment->tip_amount)->toScale(2);

        return response()->json([
            'key' => $gateway->keyId($payment->payment_mode),
            'order_id' => $payment->gateway_order_id,
            'amount' => Money::of($total->__toString(), $payment->currency)->getMinorAmount()->toInt(),
            'currency' => $payment->currency,
            'name' => $session->property->name,
            'callback_url' => $callbackUrl,
        ]);
    }

    private function verify(
        VerifyQrPaymentRequest $request,
        PosQrSession $session,
        CompleteQrOnlinePayment $complete,
        CurlecGateway $gateway,
    ): void {
        $orderId = (string) $request->validated('razorpay_order_id');
        $paymentId = (string) $request->validated('razorpay_payment_id');
        $signature = (string) $request->validated('razorpay_signature');

        $record = PosOnlinePayment::query()
            ->where('property_id', $session->property_id)
            ->where('pos_qr_session_id', $session->id)
            ->where('gateway_order_id', $orderId)
            ->first();

        if ($record === null || ! $gateway->verifySignature($record->payment_mode, $orderId, $paymentId, $signature)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('Payment verification failed. Please check with staff.')]);

            return;
        }

        $result = $complete($record->payment_mode, $orderId, $paymentId, $request->validated());

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => PosRefusalMessages::message((string) $result->refusal)]
            : ['type' => 'success', 'message' => __('Thank you! Your bill has been paid.')]);
    }
}
