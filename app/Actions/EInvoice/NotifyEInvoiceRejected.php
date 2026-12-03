<?php

namespace App\Actions\EInvoice;

use App\Actions\Notifications\NotifyConnectionProblem;
use App\Enums\EInvoiceStatus;
use App\Enums\NotificationType;
use App\Models\EInvoiceSubmission;

/**
 * Tell staff who manage e-invoices that an e-invoice became Invalid: LHDN rejected it, or it never reached LHDN. Runs
 * when the submission's status changes, so each rejection is told once.
 * See docs/04-notifications/05-in-app-notifications.md#notification-list.
 */
class NotifyEInvoiceRejected
{
    public function __construct(private NotifyConnectionProblem $notify) {}

    public function __invoke(EInvoiceSubmission $submission): void
    {
        if (! $submission->wasChanged('status') || $submission->status !== EInvoiceStatus::Invalid) {
            return;
        }

        $details = $submission->error_details ?? [];
        $notReached = ! empty($details['not_sent']) || ! empty($details['not_found_at_lhdn']);
        $property = $submission->property;

        ($this->notify)(
            $property,
            NotificationType::EInvoiceRejected,
            $notReached
                ? __('e-Invoice :number did not reach LHDN', ['number' => $submission->internal_id])
                : __('e-Invoice :number rejected by LHDN', ['number' => $submission->internal_id]),
            __('Open it to see why, then send it again.'),
            route('finance.e-invoices.show', ['property' => $property->code, 'submission' => $submission->id]),
        );
    }
}
