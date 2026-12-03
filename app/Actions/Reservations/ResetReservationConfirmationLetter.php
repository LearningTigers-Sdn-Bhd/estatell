<?php

namespace App\Actions\Reservations;

use App\Enums\Locale;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ResetReservationConfirmationLetter
{
    /**
     * Drop staff edits to one booking's letter in one language, so it prints the letter template again, and log it.
     * Returns false, without writing, when there is no edit in that language.
     */
    public function __invoke(Reservation $reservation, Locale $locale, User $actor): bool
    {
        return DB::transaction(function () use ($reservation, $locale, $actor): bool {
            if ($reservation->confirmationLetters()->where('locale', $locale)->delete() === 0) {
                return false;
            }

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.confirmation_letter_reset')
                ->withProperties(['property_id' => $reservation->property_id, 'locale' => $locale->value])
                ->log('Confirmation letter reset');

            return true;
        });
    }
}
