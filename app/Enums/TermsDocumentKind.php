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
}
