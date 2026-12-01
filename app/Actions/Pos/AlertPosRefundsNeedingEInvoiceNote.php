<?php

namespace App\Actions\Pos;

use App\Enums\PermissionEnum;
use App\Models\PosOrder;
use App\Notifications\PosRefundNeedsEInvoiceNote;
use App\Services\Notifications\MailActorResolver;
use App\Services\Pos\PosRefundsNeedingEInvoiceNote;
use App\Services\Pos\PosStaffRecipients;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;

/**
 * Tell the staff who manage e-invoices that a refund of a filed sale needs a refund note. Name the refund when only that one
 * is new, so refunds already reported are not reported again.
 */
class AlertPosRefundsNeedingEInvoiceNote
{
    public function __construct(private PosRefundsNeedingEInvoiceNote $needing, private PosStaffRecipients $recipients) {}

    public function __invoke(PosOrder $sale, ?int $refundId = null): void
    {
        $property = $sale->property;
        $rows = array_filter($this->needing->for($property, $sale->id), fn (array $row): bool => $refundId === null || $row['refundId'] === $refundId);

        if ($rows === []) {
            return;
        }

        $recipients = $this->recipients->holding($property, PermissionEnum::EInvoiceManage);

        Context::scope(function () use ($recipients, $property, $rows): void {
            foreach ($rows as $row) {
                Notification::send($recipients, new PosRefundNeedsEInvoiceNote($property->code, $property->name, (string) $row['saleNumber'], $row['amount'], $row['submissionNumber']));
            }
        }, hidden: [MailActorResolver::PROPERTY_CONTEXT_KEY => $property->id]);
    }
}
