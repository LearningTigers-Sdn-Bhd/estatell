<?php

namespace App\Notifications;

use App\Enums\MailDeliverabilityEvent;
use App\Enums\MailTeam;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells platform admins that MillionSend warned about or paused one of Estatell's mail teams. Platform users have no
 * property, so it does not use the property notification preferences. The rate and limit are shown as MillionSend sent
 * them (to verify: fraction or percent). See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
class MailTeamDeliverabilityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public MailTeam $team,
        public MailDeliverabilityEvent $event,
        public ?string $metric,
        public ?string $rate,
        public ?string $limit,
        public ?int $windowDays,
        public ?string $dashboardUrl,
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
        $message = (new MailMessage)
            ->markdown('notifications::email', [
                'mailTitle' => $this->event->title($this->team),
                'mailDetails' => array_filter([
                    __('Team') => $this->team->label(),
                    __('Measure') => $this->metric === null ? null : str_replace('_', ' ', $this->metric),
                    __('Rate') => $this->rate,
                    __('Limit') => $this->limit,
                    __('Window') => $this->windowDays === null ? null : __(':days days', ['days' => $this->windowDays]),
                ], fn (?string $value): bool => $value !== null),
            ])
            ->subject($this->event->title($this->team))
            ->line($this->body());

        return $this->dashboardUrl === null ? $message : $message->action(__('Open MillionSend'), $this->dashboardUrl);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'mail_team_deliverability',
            'title' => $this->event->title($this->team),
            'body' => $this->body(),
            'team' => $this->team->value,
            'event' => $this->event->value,
        ];
    }

    private function body(): string
    {
        return match ($this->event) {
            MailDeliverabilityEvent::Warning => __('Bounces or spam reports crossed MillionSend\'s risk line. Check Sending health on the properties with the most bounces before the team is paused.'),
            MailDeliverabilityEvent::Paused => $this->team->pausedEffect().' '.__('Clear the banner in Admin once MillionSend has reinstated it.'),
        };
    }
}
