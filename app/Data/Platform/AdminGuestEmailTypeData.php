<?php

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/**
 * One email of a month on Admin › Property › Emails, shown when the month row is opened. Each recipient counts as one
 * email. See docs/38-guest-emails/07-email-counts.md#counting.
 */
class AdminGuestEmailTypeData extends Data
{
    /**
     * @param  string  $email  The `GuestEmail` value.
     * @param  string|null  $contentScore  The average content score, one decimal. Null when none was scored.
     */
    public function __construct(
        public string $email,
        public string $label,
        public int $sent,
        public int $delivered,
        public int $bounced,
        public ?string $contentScore,
    ) {}
}
