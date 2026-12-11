<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells a guest that their online booking is confirmed: the property's own subject and message (Settings › Emails),
 * then the booking details and the Manage booking button, which the property cannot remove. A guest is not a user, so it goes by
 * mail to the address on the hold and skips the preference matrix. The data is copied in, so the message does not depend
 * on the reservation when it is built. See docs/04-notifications/01-notification-types.md.
 */
class OnlineBookingConfirmed extends GuestEmailNotification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $paragraphs  The message, already filled in, one paragraph each.
     * @param  list<string>  $rooms
     */
    public function __construct(
        public string $subject,
        public array $paragraphs,
        public string $reference,
        public string $shortCode,
        public string $propertyName,
        public string $arrivalDate,
        public string $departureDate,
        public array $rooms,
        public string $amountPaid,
        public string $manageUrl,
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
        $message = $this->guestMailMessage()
            ->markdown('notifications::email', [
                'mailTitle' => $this->subject,
                'propertyName' => $this->propertyName,
                'mailDetails' => [
                    __('Reference') => $this->reference,
                    __('Booking code') => $this->shortCode,
                    __('Check-in') => $this->arrivalDate,
                    __('Check-out') => $this->departureDate,
                    __('Rooms') => implode(', ', $this->rooms),
                    __('Paid') => $this->amountPaid,
                ],
            ])
            ->subject($this->subject);

        foreach ($this->paragraphs as $paragraph) {
            $message->line($paragraph);
        }

        return $message->action(__('Manage booking'), $this->manageUrl);
    }
}
