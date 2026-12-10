<?php

namespace App\Enums;

/**
 * MillionSend's team-level webhooks: a team's hard-bounce or complaint rate crossed the risk line (`Warning`, once per
 * episode) or the pause line (`Paused`, new sends refused). MillionSend sends no event when a team is reinstated.
 * See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
enum MailDeliverabilityEvent: string
{
    case Warning = 'deliverability.warning';
    case Paused = 'deliverability.paused';

    public function title(MailTeam $team): string
    {
        return match ($this) {
            self::Warning => __(':team is at risk with MillionSend', ['team' => $team->label()]),
            self::Paused => __(':team is paused by MillionSend', ['team' => $team->label()]),
        };
    }
}
