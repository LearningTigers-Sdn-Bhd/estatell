<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells staff by email and in-app notification that Curlec took POS money no bill used, so someone must refund it.
 */
class PosPaymentUnapplied extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $propertyCode,
        public string $propertyName,
        public string $outletName,
        public string $amount,
        public string $reference,
    ) {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => __('Payment not applied to a bill'),
                'propertyName' => $this->propertyName,
            ])
            ->subject(__('POS payment of :amount not applied to a bill at :outlet', ['amount' => $this->amount, 'outlet' => $this->outletName]))
            ->line($this->body())
            ->action(__('Open POS receipts'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'pos_payment_unapplied',
            'title' => __('Payment not applied to a bill'),
            'body' => $this->body(),
            'property_code' => $this->propertyCode,
            'url' => $this->url(),
        ];
    }

    private function body(): string
    {
        return __('Curlec took :amount at :outlet (reference :reference) but no bill used it. Check the check, then refund the guest from the Curlec dashboard.', ['amount' => $this->amount, 'outlet' => $this->outletName, 'reference' => $this->reference]);
    }

    private function url(): string
    {
        return route('finance.pos-orders.index', ['property' => $this->propertyCode]);
    }
}
