<?php

namespace App\Actions\Reservations;

use App\Enums\Locale;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationConfirmationLetter;
use App\Models\User;
use App\Services\Reservations\ConfirmationLetterResolver;
use Illuminate\Support\Facades\DB;

class SaveReservationConfirmationLetter
{
    public function __construct(private ConfirmationLetterResolver $resolver) {}

    /**
     * Save staff edits to one booking's letter in one language. The first save remembers the letter the text came
     * from and is logged; later saves are not, because the sheet saves while staff type. Returns null, without writing, when the reservation has no live unit and so no letter.
     * See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
     *
     * @param  array{show_recipient: bool, show_prices: bool, show_cancellation_policy: bool, show_payment_details: bool}  $switches
     */
    public function __invoke(Property $property, Reservation $reservation, Locale $locale, User $actor, string $body, array $switches): ?ReservationConfirmationLetter
    {
        $body = trim(str_replace("\r\n", "\n", $body));

        return DB::transaction(function () use ($property, $reservation, $locale, $actor, $body, $switches): ?ReservationConfirmationLetter {
            Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $edit = $reservation->confirmationLetters()->where('locale', $locale)->first();

            if ($edit === null) {
                $letter = $this->resolver->resolve($property, $reservation, $locale);

                if ($letter === null) {
                    return null;
                }

                $edit = new ReservationConfirmationLetter([
                    'property_id' => $property->id,
                    'reservation_id' => $reservation->id,
                    'locale' => $locale,
                    'terms_document_id' => $letter->document?->id,
                ]);
            }

            $first = ! $edit->exists;

            $edit->fill([
                'body' => $body,
                ...$switches,
                'updated_by' => $actor->id,
            ])->save();

            if ($first) {
                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('reservation.confirmation_letter_edited')
                    ->withProperties(['property_id' => $property->id, 'locale' => $locale->value])
                    ->log('Confirmation letter edited');
            }

            return $edit;
        });
    }
}
