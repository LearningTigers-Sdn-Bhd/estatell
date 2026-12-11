<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Gives a guest who has checked in the link to their stay page: requests, the bill, documents and check-out. The subject
 * and message are the property's own (Settings › Emails); the stay details, the door PIN, the button and the warning
 * to keep the email are fixed. A guest is not
 * a user, so it goes by mail to the address on the booking and skips the preference matrix. The data is copied in, so the
 * message does not depend on the stay when it is built. See docs/04-notifications/01-notification-types.md.
 */
class ConciergeStayLink extends GuestEmailNotification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $paragraphs  The message, already filled in, one paragraph each.
     */
    public function __construct(
        public string $subject,
        public array $paragraphs,
        public string $propertyName,
        public string $arrivalDate,
        public string $departureDate,
        public string $stayUrl,
        public ?string $roomNumber = null,
        public ?string $pinCode = null,
        public ?string $pinValidUntil = null,
        public bool $pinOnStayPage = false,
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

    /**
     * The copy in Sent emails shows the door PIN as dots, so staff reading it cannot learn the code.
     */
    public function forCopy(): static
    {
        $copy = clone $this;

        if ($copy->pinCode !== null) {
            $copy->pinCode = '••••';
        }

        return $copy;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->guestMailMessage()
            ->markdown('notifications::email', [
                'mailTitle' => $this->subject,
                'propertyName' => $this->propertyName,
                'mailDetails' => array_filter([
                    __('Check-in') => $this->arrivalDate,
                    __('Check-out') => $this->departureDate,
                    __('Room') => $this->roomNumber,
                    __('Door PIN') => $this->pinCode,
                    __('PIN valid until') => $this->pinCode === null ? null : $this->pinValidUntil,
                ]),
            ])
            ->subject($this->subject);

        foreach ($this->paragraphs as $paragraph) {
            $message->line($paragraph);
        }

        return $message
            ->when($this->pinOnStayPage, fn (MailMessage $mail) => $mail->line(__('Your door PIN is not ready yet. It will show on your stay page as soon as it is.')))
            ->action(__('Open my stay'), $this->stayUrl)
            ->line(__('Keep this email. Anyone who has the link can open your stay page.'));
    }
}
