<?php

namespace App\Enums;

use Brick\Math\BigDecimal;

/**
 * MillionSend's band for a content score out of 10. The cut-offs are MillionSend's own (docs.millionsend.com,
 * Deliverability Insights, checked 2026-12-10). See docs/38-guest-emails/08-deliverability.md#the-score.
 */
enum ContentScoreBand: string
{
    case Excellent = 'excellent';
    case Good = 'good';
    case NeedsAttention = 'needs_attention';
    case AtRisk = 'at_risk';

    public static function fromScore(string $score): self
    {
        $score = BigDecimal::of($score);

        return match (true) {
            $score->isGreaterThanOrEqualTo('9.0') => self::Excellent,
            $score->isGreaterThanOrEqualTo('7.0') => self::Good,
            $score->isGreaterThanOrEqualTo('5.0') => self::NeedsAttention,
            default => self::AtRisk,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Excellent => __('Excellent'),
            self::Good => __('Good'),
            self::NeedsAttention => __('Needs attention'),
            self::AtRisk => __('At risk'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Excellent, self::Good => Tone::Success,
            self::NeedsAttention => Tone::Warning,
            self::AtRisk => Tone::Danger,
        };
    }
}
