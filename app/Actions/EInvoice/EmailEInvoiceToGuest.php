<?php

namespace App\Actions\EInvoice;

use App\Actions\Notifications\SendGuestEmail;
use App\Enums\EInvoiceStatus;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Models\EInvoiceSubmission;
use App\Models\User;
use App\Services\EInvoice\EInvoiceGuestEmail;

class EmailEInvoiceToGuest
{
    public function __construct(private EInvoiceGuestEmail $guestEmail) {}

    /**
     * Email the guest their e-invoice, with the property's own wording. Only an e-invoice LHDN accepted has a link the
     * guest can open, so anything else is refused. An address the address check refuses is refused too, and nothing is
     * logged. Logs `einvoice.emailed` with the address.
     */
    public function __invoke(EInvoiceSubmission $submission, string $to, User $actor): EInvoiceResult
    {
        if ($submission->status !== EInvoiceStatus::Valid || $submission->is_consolidated) {
            return EInvoiceResult::refused(EInvoiceResult::REFUSAL_NOT_EMAILABLE, __('Only an e-invoice LHDN accepted can be emailed to the guest.'));
        }

        $email = $this->guestEmail->for($submission);
        if ($email['view_url'] === null) {
            return EInvoiceResult::refused(EInvoiceResult::REFUSAL_NOT_EMAILABLE, __('This e-invoice has no LHDN link yet. Press Check status, then try again.'));
        }

        $send = app(SendGuestEmail::class)($submission->property_id, $submission->reservation, GuestEmail::EInvoice, $to, $this->guestEmail->notification($email));

        if ($send->status === GuestEmailSendStatus::Skipped) {
            return EInvoiceResult::refused(EInvoiceResult::REFUSAL_ADDRESS_REFUSED, __('This address cannot receive email, or mail to it bounced before. Check it with the guest.'));
        }

        activity()
            ->performedOn($submission)
            ->causedBy($actor)
            ->event('einvoice.emailed')
            ->withProperties(['submission_id' => $submission->id, 'property_id' => $submission->property_id, 'to' => $to])
            ->log('Emailed e-invoice to guest');

        return EInvoiceResult::done($submission);
    }
}
