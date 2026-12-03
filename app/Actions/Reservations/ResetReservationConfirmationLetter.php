<?php

namespace App\Actions\Reservations;

use App\Enums\Locale;
use App\Models\Reservation;

class ResetReservationConfirmationLetter
{
    /**
     * Drop staff edits to one booking's letter in one language, so it prints the letter template again. Returns false,
     * without writing, when there is no edit in that language.
     */
    public function __invoke(Reservation $reservation, Locale $locale): bool
    {
        return $reservation->confirmationLetters()->where('locale', $locale)->delete() > 0;
    }
}
