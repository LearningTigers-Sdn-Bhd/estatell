<?php

namespace App\Services\Pos;

use App\Enums\PosOrderStatus;
use App\Enums\PosOrderType;
use App\Models\PosOrder;
use App\Models\Property;
use App\Services\EInvoice\PosOrderReportLines;

/**
 * POS refunds LHDN does not know about: the sale is on an e-invoice but the refund is on none, so someone must issue a
 * refund note against that e-invoice and record its number. A refund filed in the same monthly summary as its sale is
 * already netted, and one charged back to a room is the folio's. A rejected or cancelled e-invoice frees the sale, so its
 * refunds drop off by themselves. Reads only.
 */
class PosRefundsNeedingEInvoiceNote
{
    public function __construct(private PosOrderReportLines $reportLines) {}

    /**
     * @return list<array{refundId: int, refundNumber: string|null, saleOrderId: int, saleNumber: string|null, amount: string, submissionId: int, submissionNumber: string, submissionStatus: string}>
     */
    public function for(Property $property, ?int $saleId = null): array
    {
        $refunds = PosOrder::query()
            ->where('property_id', $property->id)
            ->where('order_type', PosOrderType::Refund->value)
            ->where('status', PosOrderStatus::Settled->value)
            ->whereNull('e_invoice_submission_id')
            ->whereNull('e_invoice_note_recorded_at')
            ->whereRaw('grand_total - folio_posted_amount > 0')
            ->when($saleId !== null, fn ($query) => $query->where('refund_for_order_id', $saleId))
            ->orderBy('id')
            ->get();

        $sales = PosOrder::query()
            ->whereIn('id', $refunds->pluck('refund_for_order_id'))
            ->whereNotNull('e_invoice_submission_id')
            ->with('eInvoiceSubmission')
            ->get()
            ->keyBy('id');

        return array_values($refunds->filter(fn (PosOrder $refund): bool => $sales->has($refund->refund_for_order_id))
            ->map(function (PosOrder $refund) use ($sales): array {
                $sale = $sales[$refund->refund_for_order_id];

                return [
                    'refundId' => $refund->id,
                    'refundNumber' => $refund->order_number,
                    'saleOrderId' => $sale->id,
                    'saleNumber' => $sale->order_number,
                    'amount' => $this->reportLines->share($refund)->__toString(),
                    'submissionId' => $sale->eInvoiceSubmission->id,
                    'submissionNumber' => $sale->eInvoiceSubmission->internal_id,
                    'submissionStatus' => $sale->eInvoiceSubmission->status->label(),
                ];
            })->all());
    }
}
