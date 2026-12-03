<?php

namespace App\Http\Controllers\Registration;

use App\Data\Property\PropertySettingsData;
use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPreset;
use App\Models\Property;
use App\Services\Property\SettingsLock;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Registration card › Terms: the terms documents guests sign, and each one's editor page.
 */
class RegistrationTermsController extends TermsDocumentController
{
    /**
     * Registration card page, Terms tab: the list of terms documents. Each row opens its own editor page.
     */
    public function index(Property $property, SettingsLock $settingsLock): Response|RedirectResponse
    {
        if ($property->settings === null) {
            return to_route('settings.edit', $property);
        }

        return Inertia::render('settings/registration-card/edit', [
            'settings' => PropertySettingsData::fromModel($property->settings, $settingsLock->locksCurrencyAndTimeZone($property)),
            'propertyName' => $property->name,
            'tab' => 'terms',
            'canManageTerms' => true,
            'termsPresets' => TermsPreset::options(),
            'defaultTermsPreset' => TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel)->value,
            'termsDocuments' => $this->documentRows($property),
        ]);
    }

    protected function kind(): TermsDocumentKind
    {
        return TermsDocumentKind::RegistrationTerms;
    }

    protected function routeName(): string
    {
        return 'settings.registration-card.terms';
    }

    protected function editPage(): string
    {
        return 'settings/registration-card/terms/edit';
    }
}
