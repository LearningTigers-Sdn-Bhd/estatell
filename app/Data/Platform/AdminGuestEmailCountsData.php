<?php

namespace App\Data\Platform;

use Spatie\LaravelData\Data;

/**
 * Admin › Property › Emails: the guest emails a property sent in each of the last 12 months, newest first, each
 * with its emails. See docs/38-guest-emails/07-email-counts.md.
 */
class AdminGuestEmailCountsData extends Data
{
    /**
     * @param  list<AdminGuestEmailMonthData>  $months  Only months with at least one email sent.
     * @param  int  $deliveryDays  How long the mail log keeps delivery results; older emails show no Delivered or Bounced.
     */
    public function __construct(
        public array $months,
        public int $deliveryDays,
    ) {}
}
