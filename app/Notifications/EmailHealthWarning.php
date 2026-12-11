<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells staff who manage settings that the property's guest emails need a look: one line per measure past its warning
 * line, with its figure. It opens Settings › Emails › General, where Sending health and Writing tips are. Sent at most
 * once a week. See docs/38-guest-emails/08-deliverability.md#owner-warning.
 */
class EmailHealthWarning extends PropertyNotification
{
    /**
     * @param  list<string>  $findings  One sentence per measure past its warning line.
     */
    public function __construct(
        public string $propertyCode,
        public string $propertyName,
        public array $findings,
    ) {
        parent::__construct(NotificationType::EmailHealthWarning);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => $this->title(),
                'propertyName' => $this->propertyName,
            ])
            ->subject($this->title());

        foreach ($this->findings as $finding) {
            $mail->line($finding);
        }

        return $mail
            ->line(__('Too many bounces or spam reports can stop guest emails for every hotel, so please check the wording and the guest addresses.'))
            ->action(__('See sending health'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title(),
            'body' => implode(' ', $this->findings),
            'property_code' => $this->propertyCode,
            'url' => $this->url(),
        ];
    }

    private function title(): string
    {
        return __('Guest emails need a look');
    }

    private function url(): string
    {
        return route('settings.emails.general', ['property' => $this->propertyCode]);
    }
}
