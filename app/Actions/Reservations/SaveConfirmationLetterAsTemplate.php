<?php

namespace App\Actions\Reservations;

use App\Actions\Registration\CreateTermsDocument;
use App\Actions\Registration\PublishRegistrationTerms;
use App\Enums\Locale;
use App\Enums\TermsDocumentKind;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\TermsDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveConfirmationLetterAsTemplate
{
    public function __construct(
        private CreateTermsDocument $createTermsDocument,
        private PublishRegistrationTerms $publishRegistrationTerms,
    ) {}

    /**
     * Turn one booking's edited letter into a new letter template. The new letter takes the edited text in this
     * language and the property type's template in the others. It is linked to no room type, so no other booking
     * changes; this booking's edit now names it. Returns null, without writing, when the booking has no edit in this
     * language. See docs/12-reservations/17-confirmation-letter.md#preview-sheet.
     */
    public function __invoke(Property $property, Reservation $reservation, Locale $locale, User $actor, string $name): ?TermsDocument
    {
        return DB::transaction(function () use ($property, $reservation, $locale, $actor, $name): ?TermsDocument {
            Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $edit = $reservation->confirmationLetters()->where('locale', $locale)->first();

            if ($edit === null) {
                return null;
            }

            $document = ($this->createTermsDocument)($property, $actor, TermsDocumentKind::ConfirmationLetter, $name);
            ($this->publishRegistrationTerms)($document, $locale, $actor, $edit->body);
            $edit->update(['terms_document_id' => $document->id, 'updated_by' => $actor->id]);

            return $document;
        });
    }
}
