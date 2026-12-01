<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\RecordPosRefundEInvoiceNote;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Finance records the refund note issued for a POS refund of a filed sale.
 */
class PosRefundEInvoiceNoteController extends Controller
{
    use RespondsToPos;

    public function __invoke(Request $request, Property $property, int $order, RecordPosRefundEInvoiceNote $record): RedirectResponse
    {
        $number = (string) $request->validate(['note_number' => ['required', 'string', 'max:100']])['note_number'];
        $this->toast($record($request->user(), $property, $order, $number)->refusal, __('Refund note recorded.'));

        return back();
    }
}
