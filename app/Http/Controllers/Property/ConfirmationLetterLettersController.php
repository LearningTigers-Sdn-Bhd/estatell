<?php

namespace App\Http\Controllers\Property;

use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPreset;
use App\Http\Controllers\Registration\TermsDocumentController;
use App\Models\Property;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Confirmation letter › Letters: the letter texts, one per room type at most, and each one's editor page.
 * They use the terms engine with `kind = confirmation_letter`. See docs/12-reservations/17-confirmation-letter.md.
 */
class ConfirmationLetterLettersController extends TermsDocumentController
{
    public function index(Property $property): Response|RedirectResponse
    {
        if ($property->settings === null) {
            return to_route('settings.edit', $property);
        }

        return Inertia::render('settings/confirmation-letter/letters', [
            'presets' => TermsPreset::options(),
            'defaultPreset' => TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel)->value,
            'documents' => $this->documentRows($property),
        ]);
    }

    protected function kind(): TermsDocumentKind
    {
        return TermsDocumentKind::ConfirmationLetter;
    }

    protected function routeName(): string
    {
        return 'settings.confirmation-letter.letters';
    }

    protected function editPage(): string
    {
        return 'settings/confirmation-letter/letters/edit';
    }
}
