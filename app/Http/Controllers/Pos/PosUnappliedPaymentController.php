<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\ResolveUnappliedPosPayment;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Finance marks money no bill used as handled.
 */
class PosUnappliedPaymentController extends Controller
{
    use RespondsToPos;

    public function __invoke(Request $request, Property $property, string $type, int $payment, ResolveUnappliedPosPayment $resolve): RedirectResponse
    {
        $note = (string) $request->validate(['note' => ['required', 'string', 'max:200']])['note'];
        $this->toast($resolve($request->user(), $property, $type, $payment, $note)->refusal, __('Marked as handled.'));

        return back();
    }
}
