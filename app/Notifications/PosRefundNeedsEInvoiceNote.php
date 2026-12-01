<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells e-invoice staff by email and in-app notification that a refunded POS sale is already on an e-invoice, so LHDN needs
 * a refund note.
 */
class PosRefundNeedsEInvoiceNote extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $propertyCode,
        public string $propertyName,
        public string $saleNumber,
        public string $amount,
        public string $submissionNumber,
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
                'mailTitle' => __('Refund note needed'),
                'propertyName' => $this->propertyName,
            ])
            ->subject(__('Refund note needed for POS receipt :receipt', ['receipt' => $this->saleNumber]))
            ->line($this->body())
            ->action(__('Open POS receipts'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'pos_refund_einvoice_note',
            'title' => __('Refund note needed'),
            'body' => $this->body(),
            'property_code' => $this->propertyCode,
            'url' => $this->url(),
        ];
    }

    private function body(): string
    {
        return __(':amount of receipt :receipt was refunded, but the sale is on e-invoice :invoice. Issue a refund note for it, then record the note number on POS receipts.', ['amount' => $this->amount, 'receipt' => $this->saleNumber, 'invoice' => $this->submissionNumber]);
    }

    private function url(): string
    {
        return route('finance.pos-orders.index', ['property' => $this->propertyCode]);
    }
}
