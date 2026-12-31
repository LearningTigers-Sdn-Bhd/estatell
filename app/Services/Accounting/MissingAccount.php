<?php

namespace App\Services\Accounting;

use App\Features\AccountingIntegration;
use App\Models\Property;
use App\Models\TransactionCode;
use Laravel\Pennant\Feature;

/**
 * Whether a posting with a code would stop the daily journal: the property sends journals to its accounting software and
 * the code has no account there. An action staff choose to do asks this first, so they map the code before they post.
 * See docs/26-accounting/01-daily-journal.md.
 */
class MissingAccount
{
    public function for(Property $property, TransactionCode $code): bool
    {
        return blank($code->gl_account_code)
            && $property->accountingConnection?->enabled === true
            && Feature::for($property)->active(AccountingIntegration::class);
    }
}
