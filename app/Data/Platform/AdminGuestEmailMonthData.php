<?php

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/**
 * One month of a property's guest emails on Admin › Property › Emails. Each recipient counts as one email.
 * See docs/38-guest-emails/07-email-counts.md#counting.
 */
class AdminGuestEmailMonthData extends Data
{
    /**
     * @param  string  $month  `Y-m`, in the property's time zone.
     * @param  string|null  $contentScore  The month's average content score, one decimal. Null when none was scored.
     * @param  list<AdminGuestEmailTypeData>  $emails  The month per email: every `GuestEmail`, the ones sent first (most first), the rest with 0.
     */
    public function __construct(
        public string $month,
        public string $label,
        public int $sent,
        public int $delivered,
        public int $bounced,
        public ?string $contentScore,
        public array $emails = [],
    ) {}
}
