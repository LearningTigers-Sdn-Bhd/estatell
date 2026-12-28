<?php

namespace App\Services\Rates\Pricing;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Raised inside a strategy when a night cannot be priced. `RateQuoteService` turns it into a refused quote. `detail` is
 * a clearer message for staff, when there is one (`PackageGuestGap`).
 */
class QuoteRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?CarbonInterface $date = null, public readonly ?string $detail = null)
    {
        parent::__construct($reason);
    }
}
