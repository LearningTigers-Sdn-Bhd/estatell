<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Thanks a guest for staying, once they are checked out, in the property's own subject and message (Settings › Emails), from the front desk or from the Concierge page: the dates and, when the
 * property has the Concierge page on, the link to the stay page where the final invoice and the receipts are. A guest is not a user,
 * so it goes by mail to the address on the stay and skips the preference matrix. The data is copied in, so the message does not
 * depend on the stay when it is built. See docs/04-notifications/01-notification-types.md.
 */
class StayCheckedOutThanks extends GuestEmailNotification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $paragraphs  The message, already filled in, one paragraph each.
     */
    public function __construct(
        public string $subject,
        public array $paragraphs,
        public string $propertyName,
        public string $reference,
        public string $arrivalDate,
        public string $checkedOutDate,
        public ?string $stayUrl = null,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = $this->guestMailMessage()
            ->markdown('notifications::email', [
                'mailTitle' => $this->subject,
                'propertyName' => $this->propertyName,
                'mailDetails' => [
                    __('Reference') => $this->reference,
                    __('Check-in') => $this->arrivalDate,
                    __('Check-out') => $this->checkedOutDate,
                ],
            ])
            ->subject($this->subject);

        foreach ($this->paragraphs as $paragraph) {
            $mail->line($paragraph);
        }

        if ($this->stayUrl !== null) {
            $mail->line(__('Your final invoice and receipts are on your stay page.'))->action(__('View your invoice and receipts'), $this->stayUrl);
        }

        return $mail;
    }
}
