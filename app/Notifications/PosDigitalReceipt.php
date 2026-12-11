<?php

namespace App\Notifications;

use App\Concerns\SendsGuestMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Digital POS receipt emailed to a guest from the register or Finance receipts screen. Includes itemized lines,
 * discounts, service charge, tax, tenders, and the LHDN e-Invoice self-claim link when eligible.
 */
class PosDigitalReceipt extends Notification implements ShouldQueue
{
    use Queueable, SendsGuestMail;

    /**
     * @param  list<array{label: string, quantity: string, total: string}>  $lines
     * @param  list<array{label: string, amount: string}>  $payments
     */
    public function __construct(
        public string $propertyName,
        public string $outletName,
        public string $orderNumber,
        public string $currencyCode,
        public string $dateLabel,
        public array $lines,
        public string $subtotal,
        public string $discountTotal,
        public string $serviceChargeTotal,
        public string $taxTotal,
        public string $roundingAdjustment,
        public string $grandTotal,
        public array $payments,
        public ?string $claimUrl = null,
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
                'mailTitle' => __('Receipt :number', ['number' => $this->orderNumber]),
                'propertyName' => $this->propertyName,
            ])
            ->subject(__('Your receipt :number from :outlet', ['number' => $this->orderNumber, 'outlet' => $this->outletName]))
            ->greeting(__('Thank you for visiting :outlet!', ['outlet' => $this->outletName]))
            ->line(__('Receipt **:number** · :date', ['number' => $this->orderNumber, 'date' => $this->dateLabel]));

        foreach ($this->lines as $line) {
            $message->line("{$line['quantity']}× {$line['label']} — {$this->currencyCode} {$line['total']}");
        }

        $totals = [__('Subtotal: :currency :amount', ['currency' => $this->currencyCode, 'amount' => $this->subtotal])];

        if ((float) $this->discountTotal > 0) {
            $totals[] = __('Discounts: -:currency :amount', ['currency' => $this->currencyCode, 'amount' => $this->discountTotal]);
        }

        if ((float) $this->serviceChargeTotal > 0) {
            $totals[] = __('Service charge: :currency :amount', ['currency' => $this->currencyCode, 'amount' => $this->serviceChargeTotal]);
        }

        if ((float) $this->taxTotal > 0) {
            $totals[] = __('Tax: :currency :amount', ['currency' => $this->currencyCode, 'amount' => $this->taxTotal]);
        }

        if ((float) $this->roundingAdjustment !== 0.0) {
            $totals[] = __('Rounding: :currency :amount', ['currency' => $this->currencyCode, 'amount' => $this->roundingAdjustment]);
        }

        $message->line(implode(' · ', $totals));
        $message->line(__('**Total paid: :currency :amount**', ['currency' => $this->currencyCode, 'amount' => $this->grandTotal]));

        if ($this->payments !== []) {
            $summary = array_map(
                fn (array $payment): string => "{$payment['label']} ({$this->currencyCode} {$payment['amount']})",
                $this->payments,
            );
            $message->line(__('Paid via: :methods', ['methods' => implode(', ', $summary)]));
        }

        if ($this->claimUrl !== null) {
            $message->action(__('Claim e-Invoice'), $this->claimUrl);
        }

        return $message->line(__('We look forward to welcoming you again at :property.', ['property' => $this->propertyName]));
    }
}
