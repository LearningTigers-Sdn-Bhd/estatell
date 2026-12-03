<?php

namespace App\Enums;

/**
 * What a terms document holds: the terms a guest signs on the registration card, or the text of a confirmation letter.
 * Both use the same versions, languages, presets and editor.
 */
enum TermsDocumentKind: string
{
    case RegistrationTerms = 'registration_terms';
    case ConfirmationLetter = 'confirmation_letter';

    public function label(): string
    {
        return match ($this) {
            self::RegistrationTerms => __('Registration terms'),
            self::ConfirmationLetter => __('Confirmation letter'),
        };
    }

    /** The folder under `resources/` that holds this kind's templates. */
    public function presetFolder(): string
    {
        return match ($this) {
            self::RegistrationTerms => 'terms',
            self::ConfirmationLetter => 'letters',
        };
    }

    /** The `TermsDocument` relation to the room types that use a document of this kind. */
    public function roomTypesRelation(): string
    {
        return match ($this) {
            self::RegistrationTerms => 'roomTypes',
            self::ConfirmationLetter => 'letterRoomTypes',
        };
    }

    /** Tick-box items (`- [ ]` lines) are for the guest signing the registration card only. */
    public function allowsChecklistItems(): bool
    {
        return $this === self::RegistrationTerms;
    }
}
