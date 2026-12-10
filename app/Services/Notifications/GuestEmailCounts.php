<?php

namespace App\Services\Notifications;

use App\Data\Platform\AdminGuestEmailCountsData;
use App\Data\Platform\AdminGuestEmailMonthData;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use App\Models\MailEvent;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many guest emails a property sent each month, for Admin › Property › Emails. Read from `guest_email_sends` on
 * page load; skipped and failed sends do not count. See docs/38-guest-emails/07-email-counts.md.
 */
class GuestEmailCounts
{
    public const int MONTHS = 12;

    public function forProperty(Property $property): AdminGuestEmailCountsData
    {
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $thisMonth = now($timeZone)->startOfMonth();
        $month = "to_char((guest_email_sends.sent_at at time zone 'UTC') at time zone ?, 'YYYY-MM')";

        $months = $this->sent($property, $thisMonth->subMonths(self::MONTHS - 1))
            ->leftJoin('mail_events', 'mail_events.id', '=', 'guest_email_sends.mail_event_id')
            ->selectRaw("{$month} as month", [$timeZone])
            ->selectRaw('sum(guest_email_sends.recipient_count) as sent')
            ->selectRaw('sum(case when mail_events.status in (?, ?) then guest_email_sends.recipient_count else 0 end) as delivered', [MailStatus::Delivered->value, MailStatus::Complained->value])
            ->selectRaw('sum(case when mail_events.status = ? and mail_events.bounce_type = ? then guest_email_sends.recipient_count else 0 end) as bounced', [MailStatus::Bounced->value, MailBounceType::Permanent->value])
            ->selectRaw('avg(guest_email_sends.content_score) as average_score')
            ->groupBy('month')
            ->orderByDesc('month')
            ->toBase()
            ->get()
            ->map(fn (object $row): AdminGuestEmailMonthData => new AdminGuestEmailMonthData(
                month: (string) $row->month,
                label: CarbonImmutable::createFromFormat('!Y-m', (string) $row->month)->format('M Y'),
                sent: (int) $row->sent,
                delivered: (int) $row->delivered,
                bounced: (int) $row->bounced,
                contentScore: $row->average_score === null ? null : (string) BigDecimal::of((string) $row->average_score)->toScale(1, RoundingMode::HalfUp),
            ));

        $byEmail = $this->sent($property, $thisMonth)
            ->selectRaw('guest_email_sends.email, sum(guest_email_sends.recipient_count) as total')
            ->groupBy('guest_email_sends.email')
            ->orderByDesc('total')
            ->orderBy('guest_email_sends.email')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['label' => GuestEmail::from((string) $row->email)->label(), 'count' => (int) $row->total]);

        return new AdminGuestEmailCountsData(
            months: array_values($months->all()),
            thisMonthLabel: $thisMonth->format('M Y'),
            byEmail: array_values($byEmail->all()),
            deliveryDays: MailEvent::RETENTION_DAYS,
        );
    }

    /**
     * @return Builder<GuestEmailSend>
     */
    private function sent(Property $property, CarbonImmutable $from): Builder
    {
        return GuestEmailSend::query()
            ->where('guest_email_sends.property_id', $property->id)
            ->where('guest_email_sends.status', GuestEmailSendStatus::Sent)
            ->where('guest_email_sends.sent_at', '>=', $from->utc());
    }
}
