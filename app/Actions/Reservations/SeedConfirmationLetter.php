<?php

namespace App\Actions\Reservations;

use App\Actions\Registration\ApplyTermsPreset;
use App\Enums\Locale;
use App\Enums\PropertyType;
use App\Enums\TermsDocumentKind;
use App\Enums\TermsPreset;
use App\Models\Property;
use App\Services\Property\CountryProfile;
use Illuminate\Support\Facades\DB;

class SeedConfirmationLetter
{
    public function __construct(private ApplyTermsPreset $applyTermsPreset) {}

    /**
     * Give a property its default "Standard" confirmation letter, version 1 in every language, from the letter
     * template for its type. A property that already has a default letter, or no type, is left alone.
     * The type defaults to the property's own, for a property that is not created yet.
     * The languages come from the country profile, or every language when there is none.
     */
    public function __invoke(Property $property, ?PropertyType $type = null, ?CountryProfile $profile = null): void
    {
        $type ??= $property->type;

        if ($type === null) {
            return;
        }

        $preset = TermsPreset::forPropertyType($type);

        DB::transaction(function () use ($property, $preset, $profile): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('is_default', true)->exists()) {
                return;
            }

            $document = $property->termsDocuments()->create(['kind' => TermsDocumentKind::ConfirmationLetter, 'name' => 'Standard', 'is_default' => true]);

            foreach ($profile?->locales() ?? Locale::cases() as $locale) {
                ($this->applyTermsPreset)($document, $locale, null, $preset);
            }
        });
    }
}
