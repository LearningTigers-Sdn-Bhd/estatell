<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerts inventory managers by email and in-app notification when one or more POS ingredients fall to or below their
 * configured low-stock threshold at an outlet.
 */
class PosLowStockAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<array{name: string, onHand: string, threshold: string, baseUnit: string}>  $items
     */
    public function __construct(
        public string $propertyCode,
        public string $propertyName,
        public string $outletName,
        public int $outletId,
        public array $items,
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
        $count = count($this->items);
        $message = (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => __('Low stock at :outlet', ['outlet' => $this->outletName]),
                'propertyName' => $this->propertyName,
            ])
            ->subject(__('Low stock alert: :count ingredient(s) at :outlet', ['count' => $count, 'outlet' => $this->outletName]))
            ->line(__(':count ingredient(s) at :outlet have reached or fallen below their low-stock threshold:', ['count' => $count, 'outlet' => $this->outletName]));

        foreach (array_slice($this->items, 0, 20) as $item) {
            $message->line("• **{$item['name']}** — {$item['onHand']} {$item['baseUnit']} on hand (threshold {$item['threshold']} {$item['baseUnit']})");
        }

        if ($count > 20) {
            $message->line(__('…and :more more ingredient(s).', ['more' => $count - 20]));
        }

        return $message->action(__('Open POS inventory'), $this->url());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $count = count($this->items);

        return [
            'type' => 'pos_low_stock_alert',
            'title' => __('Low stock at :outlet', ['outlet' => $this->outletName]),
            'body' => __(':count ingredient(s) are at or below par level.', ['count' => $count]),
            'property_code' => $this->propertyCode,
            'outlet_id' => $this->outletId,
            'url' => $this->url(),
        ];
    }

    private function url(): string
    {
        return route('settings.pos.inventory.index', ['property' => $this->propertyCode, 'outlet' => $this->outletId]);
    }
}
