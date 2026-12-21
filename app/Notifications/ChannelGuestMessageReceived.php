<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * Tells staff who reply to OTA guests that a guest wrote on Booking.com or Expedia. It carries the OTA, the guest name
 * and the start of the message, and opens the chat in the OTA messages tab of the Chat handovers inbox.
 * See docs/21-channels/10-guest-messages.md.
 */
class ChannelGuestMessageReceived extends PropertyNotification
{
    public function __construct(
        public int $threadId,
        public string $propertyCode,
        public string $propertyName,
        public string $channelName,
        public ?string $guestName,
        public string $message,
    ) {
        parent::__construct(NotificationType::ChannelGuestMessage);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => $this->title(),
                'propertyName' => $this->propertyName,
            ])
            ->subject($this->title())
            ->line($this->body())
            ->action(__('Open chat'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => $this->type->value,
            'title' => $this->title(),
            'body' => $this->body(),
            'property_code' => $this->propertyCode,
            'url' => $this->url(),
        ];
    }

    private function title(): string
    {
        return $this->guestName === null
            ? __('New message on :channel', ['channel' => $this->channelName])
            : __(':guest wrote on :channel', ['guest' => $this->guestName, 'channel' => $this->channelName]);
    }

    private function body(): string
    {
        return $this->message === '' ? __('The guest sent an attachment.') : Str::limit($this->message, 200);
    }

    private function url(): string
    {
        return route('ai-chats.ota.index', ['property' => $this->propertyCode, 'thread' => $this->threadId]);
    }
}
