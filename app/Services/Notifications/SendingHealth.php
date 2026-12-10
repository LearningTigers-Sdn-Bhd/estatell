<?php

namespace App\Services\Notifications;

use App\Data\Notifications\SendingHealthData;
use App\Data\Shared\BadgeData;
use App\Enums\ContentScoreBand;
use App\Enums\GuestEmail;
use App\Enums\GuestEmailSendStatus;
use App\Enums\MailBounceType;
use App\Enums\MailStatus;
use App\Models\GuestEmailSend;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Works out how a property's guest emails did over the last 7 days: sent, hard bounces, complaints, the average content
 * score and the emails that looked like promotions. It counts through `guest_email_sends`, so staff and app mail never
 * count. It holds the warning lines the owner warning uses too. See docs/38-guest-emails/06-sending.md#sending-health
 * and docs/38-guest-emails/08-deliverability.md#owner-warning.
 */
class SendingHealth
{
    public const int DAYS = 7;

    /** Hard bounces warn from this share of Sent, in percent... */
    public const string BOUNCE_WARNING_PERCENT = '2';

    /** ...once there are this many sends. */
    public const int MIN_SENDS_FOR_BOUNCES = 50;

    /** The content score warns below this... */
    public const string CONTENT_WARNING_BELOW = '7';

    /** ...and shows at all from this many sends. */
    public const int MIN_SENDS_FOR_SCORE = 20;

    /** How many bounce domains to list. */
    private const int BOUNCE_DOMAINS = 3;

    public function for(Property $property): SendingHealthData
    {
        $sent = $this->sent($property);
        $total = (int) $sent->count();
        $average = $total >= self::MIN_SENDS_FOR_SCORE ? $this->sent($property)->whereNotNull('content_score')->avg('content_score') : null;
        $score = $average === null ? null : BigDecimal::of((string) $average)->toScale(1, RoundingMode::HalfUp);

        $bounced = (int) $this->hardBounces($property)->count();
        $bouncedPercent = $total === 0 ? BigDecimal::zero()->toScale(1) : BigDecimal::of($bounced)->multipliedBy(100)->dividedBy($total, 1, RoundingMode::HalfUp);
        $complaints = (int) $this->sent($property)->whereHas('mailEvent', fn (Builder $event): Builder => $event->where('status', MailStatus::Complained))->count();

        return new SendingHealthData(
            days: self::DAYS,
            sent: $total,
            contentScore: $score === null ? null : (string) $score,
            contentBand: $score === null ? null : BadgeData::fromContentScoreBand(ContentScoreBand::fromScore((string) $score)),
            contentWarning: $score !== null && $score->isLessThan(self::CONTENT_WARNING_BELOW),
            minSendsForScore: self::MIN_SENDS_FOR_SCORE,
            bounced: $bounced,
            bouncedPercent: (string) $bouncedPercent,
            bouncedWarning: $total >= self::MIN_SENDS_FOR_BOUNCES && $bouncedPercent->isGreaterThanOrEqualTo(self::BOUNCE_WARNING_PERCENT),
            complaints: $complaints,
            complaintsWarning: $complaints > 0,
            promotions: $this->promotions($property),
            bounceDomains: $this->bounceDomains($property),
        );
    }

    /**
     * @return Builder<GuestEmailSend>
     */
    private function sent(Property $property): Builder
    {
        return GuestEmailSend::query()
            ->where('property_id', $property->id)
            ->where('status', GuestEmailSendStatus::Sent)
            ->where('sent_at', '>=', now()->subDays(self::DAYS));
    }

    /**
     * @return Builder<GuestEmailSend>
     */
    private function hardBounces(Property $property): Builder
    {
        return $this->sent($property)->whereHas('mailEvent', fn (Builder $event): Builder => $event
            ->where('status', MailStatus::Bounced)
            ->where('bounce_type', MailBounceType::Permanent));
    }

    /**
     * @return list<array{email: string, label: string, count: int}>
     */
    private function promotions(Property $property): array
    {
        return array_values($this->sent($property)
            ->where('marketing', true)
            ->selectRaw('email, count(*) as total')
            ->groupBy('email')
            ->orderByDesc('total')
            ->orderBy('email')
            ->toBase()
            ->get()
            ->map(function (object $row): array {
                $email = GuestEmail::from((string) $row->email);

                return ['email' => $email->value, 'label' => $email->label(), 'count' => (int) $row->total];
            })
            ->all());
    }

    /**
     * The recipient domains with the most hard bounces. `recipient` is encrypted, so the bounced sends are read and
     * grouped here; a property has only a few. CipherSweet decrypts a row only with all its encrypted columns, so
     * `recipients` is read too.
     *
     * @return list<array{domain: string, count: int}>
     */
    private function bounceDomains(Property $property): array
    {
        $counts = $this->hardBounces($property)
            ->get(['id', 'recipients', 'recipient'])
            ->countBy(fn (GuestEmailSend $send): string => mb_strtolower(Str::afterLast($send->recipient, '@')))
            ->sortKeys()
            ->sortDesc()
            ->take(self::BOUNCE_DOMAINS);

        return array_values($counts->map(fn (int $count, string $domain): array => ['domain' => $domain, 'count' => $count])->all());
    }
}
