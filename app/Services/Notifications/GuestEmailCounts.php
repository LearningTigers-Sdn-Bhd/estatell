<?php

namespace App\Services\Notifications;

use App\Data\Platform\AdminGuestEmailCountsData;
use App\Data\Platform\AdminGuestEmailMonthData;
use App\Data\Platform\AdminGuestEmailTypeData;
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
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * How many guest emails a property sent each month, for Admin › Property › Emails. Each month also has its
 * emails. Read from `guest_email_sends` on page load; skipped and failed sends do not count. See docs/38-guest-emails/07-email-counts.md.
 */
class GuestEmailCounts
{
    public const int MONTHS = 12;

    public function forProperty(Property $property): AdminGuestEmailCountsData
    {
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $from = now($timeZone)->startOfMonth()->subMonths(self::MONTHS - 1);

        $emails = $this->totals($property, $from, $timeZone, byEmail: true)
            ->orderByDesc('sent')
            ->orderBy('guest_email_sends.email')
            ->get()
            ->groupBy('month')
            ->map(fn (Collection $rows): array => $this->everyEmail($rows));

        $months = $this->totals($property, $from, $timeZone, byEmail: false)
            ->orderByDesc('month')
            ->get()
            ->map(fn (object $row): AdminGuestEmailMonthData => new AdminGuestEmailMonthData(
                month: (string) $row->month,
                label: CarbonImmutable::createFromFormat('!Y-m', (string) $row->month)->format('M Y'),
                sent: (int) $row->sent,
                delivered: (int) $row->delivered,
                bounced: (int) $row->bounced,
                contentScore: $this->score($row->average_score),
                emails: $emails->get((string) $row->month, []),
            ));

        return new AdminGuestEmailCountsData(
            months: array_values($months->all()),
            deliveryDays: MailEvent::RETENTION_DAYS,
        );
    }

    /**
     * Sent, Delivered, Bounced (hard bounces) and the average content score per month, or per month and email.
     */
    private function totals(Property $property, CarbonImmutable $from, string $timeZone, bool $byEmail): QueryBuilder
    {
        $month = "to_char((guest_email_sends.sent_at at time zone 'UTC') at time zone ?, 'YYYY-MM')";

        return $this->sent($property, $from)
            ->leftJoin('mail_events', 'mail_events.id', '=', 'guest_email_sends.mail_event_id')
            ->selectRaw("{$month} as month", [$timeZone])
            ->when($byEmail, fn (Builder $query): Builder => $query->addSelect('guest_email_sends.email')->groupBy('guest_email_sends.email'))
            ->selectRaw('sum(guest_email_sends.recipient_count) as sent')
            ->selectRaw('sum(case when mail_events.status in (?, ?) then guest_email_sends.recipient_count else 0 end) as delivered', [MailStatus::Delivered->value, MailStatus::Complained->value])
            ->selectRaw('sum(case when mail_events.status = ? and mail_events.bounce_type = ? then guest_email_sends.recipient_count else 0 end) as bounced', [MailStatus::Bounced->value, MailBounceType::Permanent->value])
            ->selectRaw('avg(guest_email_sends.content_score) as average_score')
            ->groupBy('month')
            ->toBase();
    }

    /**
     * Every `GuestEmail` of a month: the ones sent, most first, then the rest with 0.
     *
     * @param  Collection<int, stdClass>  $rows
     * @return list<AdminGuestEmailTypeData>
     */
    private function everyEmail(Collection $rows): array
    {
        $sent = $rows->map(fn (stdClass $row): AdminGuestEmailTypeData => new AdminGuestEmailTypeData(
            email: (string) $row->email,
            label: GuestEmail::from((string) $row->email)->label(),
            sent: (int) $row->sent,
            delivered: (int) $row->delivered,
            bounced: (int) $row->bounced,
            contentScore: $this->score($row->average_score),
        ));

        $notSent = collect(GuestEmail::cases())
            ->reject(fn (GuestEmail $email): bool => $sent->contains('email', $email->value))
            ->map(fn (GuestEmail $email): AdminGuestEmailTypeData => new AdminGuestEmailTypeData(
                email: $email->value,
                label: $email->label(),
                sent: 0,
                delivered: 0,
                bounced: 0,
                contentScore: null,
            ));

        return array_values($sent->concat($notSent)->all());
    }

    private function score(mixed $average): ?string
    {
        return $average === null ? null : (string) BigDecimal::of((string) $average)->toScale(1, RoundingMode::HalfUp);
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
