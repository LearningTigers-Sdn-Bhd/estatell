<?php

namespace App\Data\Platform;

use App\Data\Shared\BadgeData;
use App\Enums\ContentScoreBand;
use App\Enums\MailGuardrailStatus;
use Spatie\LaravelData\Data;

/**
 * The Guest emails card of Admin › Settings: the MillionSend guest team's score over the last 30 days. Every property
 * shares this team. See docs/38-guest-emails/08-deliverability.md#for-platform-admins.
 */
class GuestEmailTeamData extends Data
{
    /**
     * @param  bool  $reachable  False when MillionSend did not answer; the other figures are then empty.
     * @param  string|null  $score  The team score out of 10, one decimal. Null with no emails scored yet.
     * @param  string|null  $outcomeScore  Null while MillionSend has too few sends to judge bounces and complaints.
     */
    public function __construct(
        public bool $reachable,
        public ?string $score,
        public ?BadgeData $band,
        public ?string $contentScore,
        public ?string $outcomeScore,
        public ?BadgeData $guardrail,
        public int $emailsSent,
        public int $windowDays,
        public ?string $checkedAt,
    ) {}

    /**
     * @param  array<string, mixed>  $response  The body of `GET /deliverability`.
     */
    public static function fromResponse(array $response, string $checkedAt): self
    {
        $band = is_string($response['band'] ?? null) ? ContentScoreBand::tryFrom($response['band']) : null;
        $guardrail = is_string($response['guardrail_status'] ?? null) ? MailGuardrailStatus::tryFrom($response['guardrail_status']) : null;

        return new self(
            reachable: true,
            score: self::oneDecimal($response['score'] ?? null),
            band: $band === null ? null : BadgeData::fromContentScoreBand($band),
            contentScore: self::oneDecimal($response['content_score'] ?? null),
            outcomeScore: self::oneDecimal($response['outcome_score'] ?? null),
            guardrail: $guardrail === null ? null : BadgeData::fromMailGuardrailStatus($guardrail),
            emailsSent: (int) ($response['emails_sent'] ?? 0),
            windowDays: (int) ($response['window_days'] ?? 30),
            checkedAt: $checkedAt,
        );
    }

    public static function unavailable(): self
    {
        return new self(false, null, null, null, null, null, 0, 30, null);
    }

    private static function oneDecimal(mixed $value): ?string
    {
        return is_numeric($value) ? number_format((float) $value, 1, '.', '') : null;
    }
}
