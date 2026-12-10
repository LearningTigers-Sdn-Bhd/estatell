<?php

namespace App\Services\Platform;

use App\Data\Platform\MailTeamPauseData;
use App\Enums\MailTeam;

/**
 * The MillionSend teams that are paused, for the admin banner. Read from the cached platform settings row.
 * See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
class MailTeamPauses
{
    public function __construct(private PlatformSettings $platformSettings) {}

    /**
     * @return list<MailTeamPauseData>
     */
    public function current(): array
    {
        $settings = $this->platformSettings->current();
        $pauses = [];

        foreach (MailTeam::cases() as $team) {
            $pausedAt = $settings->getAttribute($team->pausedColumn());

            if ($pausedAt !== null) {
                $pauses[] = MailTeamPauseData::fromTeam($team, $pausedAt);
            }
        }

        return $pauses;
    }
}
