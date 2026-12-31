<?php

namespace App\Enums;

/**
 * What a payment on a trip's folio pays for: every stay of the trip, split by what each owes, or this stay only. See
 * docs/14-payments/01-payments-and-refunds.md#pay-for.
 */
enum TripPaymentScope: string
{
    case WholeTrip = 'whole_trip';
    case ThisStay = 'this_stay';
}
