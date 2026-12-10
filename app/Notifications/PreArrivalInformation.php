<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the booker about their stay, 2 days before arrival, in the property's own subject and message
 * (Settings › Emails), then the booking details, which the property cannot remove. A booking made on the booking
 * website also gets the Manage booking button; other bookings have no such page. The data is copied in, so the message
 * does not depend on the reservation when it is built. See docs/38-guest-emails/05-automatic-emails.md#reminders.
 */
class PreArrivalInformation extends GuestEmailNotification implements ShouldQueue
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
        public string $shortCode,
        public string $arrivalDate,
        public string $departureDate,
        public ?string $manageUrl = null,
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
                ],
            ])
            ->subject($this->subject);

        foreach ($this->paragraphs as $paragraph) {
            $message->line($paragraph);
        }

        if ($this->manageUrl !== null) {
            $message->action(__('Manage booking'), $this->manageUrl);
        }

        return $message;
    }
}
