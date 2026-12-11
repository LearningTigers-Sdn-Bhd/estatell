<?php

namespace App\Data\Platform;

use App\Enums\MailTeam;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * A MillionSend team that is paused, for the admin banner. See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
class MailTeamPauseData extends Data
{
    public function __construct(
        public MailTeam $team,
        public string $label,
        public string $effect,
        public string $pausedAt,
    ) {}

    public static function fromTeam(MailTeam $team, CarbonImmutable $pausedAt): self
    {
        return new self($team, $team->label(), $team->pausedEffect(), $pausedAt->toIso8601String());
    }
}
