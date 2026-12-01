<?php

namespace App\Services\Payments;

use App\Enums\PaymentMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * The one class that talks to Curlec, which documents the Razorpay API. Order notes hold only the app name and the hold
 * token, because guest identity data never goes to the gateway. With no secret set, every signature fails. Each call
 * names the payment mode, which picks the live or the test keys.
 * See docs/29-booking-engine/04-payment.md#gateway-code and #payment-mode.
 */
class CurlecGateway
{
    public function keyId(PaymentMode $mode): string
    {
        return $this->credential($mode, 'key_id');
    }

    public function account(): string
    {
        return (string) config('services.curlec.account');
    }

    public function isConfigured(PaymentMode $mode): bool
    {
        return $this->credential($mode, 'key_id') !== '' && $this->credential($mode, 'key_secret') !== '';
    }

    /**
     * Create an exact-amount single-use dynamic DuitNow QR code and return its provider ID and QR content/image URL.
     *
     * @param  array<string, string>  $notes
     * @return array{id: string, qr_payload: string|null, qr_image_url: string|null, raw: array<string, mixed>}
     *
     * @throws CurlecRequestFailed
     */
    public function createDynamicQr(PaymentMode $mode, int $amountInSubunits, string $name, string $description, CarbonImmutable $closeBy, array $notes = []): array
    {
        try {
            $response = Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post(rtrim((string) config('services.curlec.base_url'), '/').'/payments/qr_codes', [
                    'type' => 'duitnow_qr',
                    'name' => Str::limit($name, 80, ''),
                    'usage' => 'single_use',
                    'fixed_amount' => true,
                    'payment_amount' => $amountInSubunits,
                    'description' => Str::limit($description, 255, ''),
                    'close_by' => $closeBy->getTimestamp(),
                    'notes' => ['app' => 'estatell', ...$notes],
                ]);
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $qrId = $response->json('id');

        if (! $response->successful() || ! is_string($qrId) || $qrId === '') {
            throw new CurlecRequestFailed('Curlec refused the dynamic QR with status '.$response->status().'.');
        }

        $raw = $response->json();
        $payload = is_string($response->json('image_content')) && $response->json('image_content') !== ''
            ? (string) $response->json('image_content')
            : (is_string($response->json('qr_string')) && $response->json('qr_string') !== '' ? (string) $response->json('qr_string') : null);
        $imageUrl = is_string($response->json('image_url')) && $response->json('image_url') !== ''
            ? (string) $response->json('image_url')
            : null;

        return [
            'id' => $qrId,
            'qr_payload' => $payload,
            'qr_image_url' => $imageUrl,
            'raw' => is_array($raw) ? $raw : [],
        ];
    }

    /**
     * Close an active dynamic QR code so it can no longer be paid. Best-effort: ignores network or already-closed errors.
     */
    public function closeDynamicQr(PaymentMode $mode, string $qrId): void
    {
        if (! $this->isConfigured($mode)) {
            return;
        }

        try {
            Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->post(rtrim((string) config('services.curlec.base_url'), '/').'/payments/qr_codes/'.rawurlencode($qrId).'/close');
        } catch (ConnectionException) {
            // Closing an abandoned QR is best-effort; expiry still prevents late payment.
        }
    }

    /**
     * Create an order and return its ID. `$amountInSubunits` is the smallest currency unit, such as sen.
     *
     * @throws CurlecRequestFailed
     */
    public function createOrder(PaymentMode $mode, int $amountInSubunits, string $currency, string $receipt, string $holdToken): string
    {
        try {
            $response = Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post(rtrim((string) config('services.curlec.base_url'), '/').'/orders', [
                    'amount' => $amountInSubunits,
                    'currency' => $currency,
                    'receipt' => $receipt,
                    'notes' => ['app' => 'estatell', 'hold' => $holdToken],
                ]);
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $orderId = $response->json('id');

        if (! $response->successful() || ! is_string($orderId) || $orderId === '') {
            throw new CurlecRequestFailed('Curlec refused the order with status '.$response->status().'.');
        }

        return $orderId;
    }

    /**
     * The ID of the captured payment on an order, or null while none is. Lets us catch up when the guest paid but neither
     * the page nor the webhook told us, such as a bank redirect that never came back.
     *
     * @throws CurlecRequestFailed
     */
    public function capturedPaymentId(PaymentMode $mode, string $orderId): ?string
    {
        try {
            $response = Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->get(rtrim((string) config('services.curlec.base_url'), '/').'/orders/'.rawurlencode($orderId).'/payments');
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        if (! $response->successful()) {
            throw new CurlecRequestFailed('Curlec answered the order lookup with status '.$response->status().'.');
        }

        foreach ((array) $response->json('items') as $payment) {
            if (($payment['status'] ?? null) === 'captured' && is_string($payment['id'] ?? null)) {
                return $payment['id'];
            }
        }

        return null;
    }

    /**
     * Ask Curlec to refund part or all of a payment, and return the refund's ID. `$receipt` is Curlec's idempotency key, so
     * a repeat returns null: the first request reached Curlec, and the webhook will report it. `$refundId` goes in the notes,
     * so a webhook that arrives before this answer still finds its row.
     *
     * @throws CurlecRequestFailed Worth asking again: Curlec is unreachable, its balance is too low, or the payment is busy.
     * @throws CurlecRefundRefused Asking again will not help.
     */
    public function refund(PaymentMode $mode, string $paymentId, int $amountInSubunits, string $receipt, int $refundId): ?string
    {
        try {
            $response = Http::withBasicAuth($this->keyId($mode), $this->credential($mode, 'key_secret'))
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(15)
                ->post(rtrim((string) config('services.curlec.base_url'), '/').'/payments/'.rawurlencode($paymentId).'/refund', [
                    'amount' => $amountInSubunits,
                    'receipt' => $receipt,
                    'notes' => ['app' => 'estatell', 'refund' => (string) $refundId],
                ]);
        } catch (ConnectionException) {
            throw new CurlecRequestFailed('Curlec could not be reached.');
        }

        $curlecRefundId = $response->json('id');

        if ($response->successful() && is_string($curlecRefundId) && $curlecRefundId !== '') {
            return $curlecRefundId;
        }

        $description = (string) $response->json('error.description');

        if (Str::contains($description, 'duplicate', ignoreCase: true)) {
            return null;
        }

        if ($response->serverError() || in_array($response->status(), [401, 429], true) || Str::contains($description, ['balance', 'in progress', 'already running'], ignoreCase: true)) {
            throw new CurlecRequestFailed($description !== '' ? $description : 'Curlec answered the refund with status '.$response->status().'.');
        }

        throw new CurlecRefundRefused($description !== '' ? $description : 'Curlec refused the refund with status '.$response->status().'.');
    }

    /**
     * Whether the signature the guest's browser brought back was made by Curlec for this order and payment.
     */
    public function verifySignature(PaymentMode $mode, string $orderId, string $paymentId, string $signature): bool
    {
        return $this->matches($orderId.'|'.$paymentId, $this->credential($mode, 'key_secret'), $signature);
    }

    /**
     * Whether a webhook's signature matches its raw body.
     */
    public function verifyWebhook(PaymentMode $mode, string $rawBody, string $signature): bool
    {
        return $this->matches($rawBody, $this->credential($mode, 'webhook_secret'), $signature);
    }

    /**
     * A live key from `services.curlec`, or a test key from `services.curlec.test`. A test key never falls back to the
     * live one, so a Test site cannot take real money.
     */
    private function credential(PaymentMode $mode, string $name): string
    {
        return (string) config($mode === PaymentMode::Test ? "services.curlec.test.{$name}" : "services.curlec.{$name}");
    }

    private function matches(string $message, string $secret, string $signature): bool
    {
        return $secret !== '' && $signature !== '' && hash_equals(hash_hmac('sha256', $message, $secret), $signature);
    }
}
