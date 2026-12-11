<?php

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/**
 * A property's guest email health over the last 7 days, for the Bounce % and Content columns of Admin › Properties.
 * See docs/38-guest-emails/08-deliverability.md#for-platform-admins.
 */
class AdminEmailHealthData extends Data
{
    /**
     * @param  string  $bouncedPercent  Hard bounces as a share of Sent, one decimal.
     * @param  string|null  $contentScore  The average content score, one decimal. Null with too few emails to judge.
     */
    public function __construct(
        public int $sent,
        public string $bouncedPercent,
        public bool $bouncedWarning,
        public ?string $contentScore,
        public bool $contentWarning,
    ) {}
}
