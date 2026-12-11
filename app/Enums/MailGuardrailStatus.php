<?php

namespace App\Enums;

/**
 * MillionSend's sending guardrail for the guest team, from `GET /deliverability`. `Paused` means the team sends
 * nothing until MillionSend reinstates it. See docs/38-guest-emails/08-deliverability.md#the-score.
 */
enum MailGuardrailStatus: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Ok => __('Sending'),
            self::Warning => __('Warning'),
            self::Paused => __('Paused'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Ok => Tone::Success,
            self::Warning => Tone::Warning,
            self::Paused => Tone::Danger,
        };
    }
}
