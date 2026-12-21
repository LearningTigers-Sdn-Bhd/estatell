<?php

namespace App\Actions\Reservations;

use App\Models\BookingSource;
use RuntimeException;
use Throwable;

/**
 * The booking source itself is saved, but its logo could not be stored or removed. The logo the source had before is
 * kept. The controller tells staff, so they do not create the source again.
 */
class BookingSourceLogoFailedException extends RuntimeException
{
    public function __construct(public readonly BookingSource $source, Throwable $previous)
    {
        parent::__construct("The logo of booking source {$source->id} could not be saved.", previous: $previous);
    }
}
