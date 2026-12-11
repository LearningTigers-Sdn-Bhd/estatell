<?php

namespace App\Data\Notifications;

use App\Data\Shared\BadgeData;
use Spatie\LaravelData\Data;

/**
 * Sending health of a property's guest emails over the last 7 days, for Settings › Emails › General. A figure past its
 * warning line has its warning flag on. See docs/38-guest-emails/06-sending.md#sending-health.
 */
class SendingHealthData extends Data
{
    /**
     * @param  string|null  $contentScore  The average content score, one decimal. Null with too few emails to judge.
     * @param  string  $bouncedPercent  Hard bounces as a share of Sent, one decimal.
     * @param  list<array{email: string, label: string, count: int}>  $promotions  Emails that looked like promotions, most first.
     * @param  list<array{domain: string, count: int}>  $bounceDomains  The recipient domains with the most hard bounces.
     */
    public function __construct(
        public int $days,
        public int $sent,
        public ?string $contentScore,
        public ?BadgeData $contentBand,
        public bool $contentWarning,
        public int $minSendsForScore,
        public int $bounced,
        public string $bouncedPercent,
        public bool $bouncedWarning,
        public int $complaints,
        public bool $complaintsWarning,
        public array $promotions,
        public array $bounceDomains,
    ) {}

    /**
     * Whether any figure is past its warning line.
     */
    public function needsAttention(): bool
    {
        return $this->contentWarning || $this->bouncedWarning || $this->complaintsWarning || $this->promotions !== [];
    }
}
