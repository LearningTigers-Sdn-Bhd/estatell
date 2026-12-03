<?php

namespace App\Services\Reservations;

use App\Data\Reservations\ConfirmationLetterSheetData;
use App\Enums\Locale;
use App\Models\Property;
use App\Models\Reservation;
use Illuminate\Support\Traits\Localizable;

/**
 * What the confirmation letter preview sheet shows: the letter as the PDF would print it, built in the letter's
 * language, with the text left raw so staff can edit it. It writes nothing.
 * See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
 */
class ConfirmationLetterSheet
{
    use Localizable;

    public function __construct(
        private ConfirmationLetterResolver $resolver,
        private ConfirmationLetterBuilder $builder,
    ) {}

    /**
     * Null when the reservation has no live unit.
     */
    public function for(Property $property, Reservation $reservation, ?Locale $requested, bool $canEdit, bool $canSaveAsTemplate): ?ConfirmationLetterSheetData
    {
        $letter = $this->resolver->resolve($property, $reservation, $requested);

        if ($letter === null) {
            return null;
        }

        return $this->withLocale($letter->locale->value, fn (): ConfirmationLetterSheetData => ConfirmationLetterSheetData::forLetter(
            $property,
            $letter,
            $this->builder->for($property, $reservation, $letter, withEditSwitches: false),
            $this->builder->placeholderValues($property, $reservation, $letter),
            $canEdit,
            $canSaveAsTemplate,
        ));
    }
}
