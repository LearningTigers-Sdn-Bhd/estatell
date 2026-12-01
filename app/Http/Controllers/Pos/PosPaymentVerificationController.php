<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\VerifyPosPayment;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Http\Requests\Pos\VerifyPosPaymentRequest;
use App\Models\PosOrderPayment;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;

class PosPaymentVerificationController extends Controller
{
    use RespondsToPos;

    public function verify(
        VerifyPosPaymentRequest $request,
        Property $property,
        int $payment,
        VerifyPosPayment $verifyPosPayment,
    ): RedirectResponse {
        $model = PosOrderPayment::query()->where('property_id', $property->id)->findOrFail($payment);
        $reference = $request->validated('reference');
        $result = $verifyPosPayment($request->user(), $property, $model, is_string($reference) ? $reference : null);
        $this->toast($result->refusal, __('Payment marked as verified.'));

        return back();
    }
}
