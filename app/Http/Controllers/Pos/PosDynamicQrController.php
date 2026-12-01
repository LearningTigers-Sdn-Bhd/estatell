<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\CreatePosDynamicQr;
use App\Enums\PosDynamicQrStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Http\Requests\Pos\CreatePosDynamicQrRequest;
use App\Models\PosDynamicQr;
use App\Models\PosOrder;
use App\Models\Property;
use App\Services\Pos\PosReceiptClaimQr;
use App\Services\Pos\PosRefusalMessages;
use Illuminate\Http\JsonResponse;

class PosDynamicQrController extends Controller
{
    use RespondsToPos;

    public function store(
        CreatePosDynamicQrRequest $request,
        Property $property,
        int $order,
        CreatePosDynamicQr $createPosDynamicQr,
        PosReceiptClaimQr $qrRenderer,
    ): JsonResponse {
        $model = PosOrder::query()->where('property_id', $property->id)->findOrFail($order);
        $amount = $request->validated('amount');
        $result = $createPosDynamicQr($this->actor($request), $property, $model, is_string($amount) ? $amount : null);

        if ($result->isRefused() || ! $result->model instanceof PosDynamicQr) {
            return response()->json([
                'message' => PosRefusalMessages::message((string) $result->refusal),
                'code' => $result->refusal,
            ], 422);
        }

        return response()->json(['dynamicQr' => $this->present($result->model, $qrRenderer)], 201);
    }

    public function show(Property $property, int $order, int $qr, PosReceiptClaimQr $qrRenderer): JsonResponse
    {
        $model = PosDynamicQr::query()
            ->where('property_id', $property->id)
            ->where('pos_order_id', $order)
            ->findOrFail($qr);

        if ($model->isExpired()) {
            $model->forceFill(['status' => PosDynamicQrStatus::Expired])->save();
        }

        return response()->json(['dynamicQr' => $this->present($model, $qrRenderer)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(PosDynamicQr $qr, PosReceiptClaimQr $qrRenderer): array
    {
        return [
            'id' => $qr->id,
            'providerQrId' => $qr->provider_qr_id,
            'amount' => $qr->amount,
            'currency' => $qr->currency,
            'status' => $qr->status->value,
            'statusLabel' => $qr->status->label(),
            'gatewayPaymentId' => $qr->gateway_payment_id,
            'qrSvg' => $qr->qr_payload === null ? null : $qrRenderer->svg($qr->qr_payload),
            'qrImageUrl' => $qr->qr_image_url,
            'expiresAt' => $qr->expires_at->toIso8601String(),
            'paidAt' => $qr->paid_at?->toIso8601String(),
        ];
    }
}
