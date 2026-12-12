<?php

namespace App\Data\Property;

use App\Models\Property;
use App\Models\PropertyLicence;
use App\Services\Guests\CountryOptions;
use App\Services\Property\CountryProfiles;
use Spatie\LaravelData\Data;

/**
 * The property identity on the Profile tab (`coordinates` is the location read from the Google Maps link, as "lat, lng"), and the values the printing preview draws its letterhead from.
 */
class PropertyProfileData extends Data
{
    /**
     * @param  list<string>  $printedLicences  The licences marked to print, as "{issuer} {number}".
     */
    public function __construct(
        public string $name,
        public ?string $legalName,
        public ?string $typeLabel,
        public ?string $countryName,
        public ?string $addressLine1,
        public ?string $addressLine2,
        public ?string $city,
        public ?string $stateCode,
        public ?string $postalCode,
        public ?string $contactPhone,
        public ?string $contactEmail,
        public ?string $about,
        public ?string $googleMapsUrl,
        public ?string $coordinates,
        public ?string $registrationNumber,
        public string $registrationNumberLabel,
        public ?string $tin,
        public string $tinLabel,
        public ?string $logoUrl,
        public array $printedLicences,
    ) {}

    public static function fromModel(Property $property): self
    {
        $logo = $property->getFirstMedia(Property::LOGO);
        $profile = CountryProfiles::for((string) $property->country_code);

        return new self(
            name: $property->name,
            legalName: $property->legal_name,
            typeLabel: $property->type?->label(),
            countryName: app(CountryOptions::class)->name($property->country_code),
            addressLine1: $property->address_line1,
            addressLine2: $property->address_line2,
            city: $property->city,
            stateCode: $property->state_code,
            postalCode: $property->postal_code,
            contactPhone: $property->contact_phone,
            contactEmail: $property->contact_email,
            about: $property->about,
            googleMapsUrl: $property->google_maps_url,
            coordinates: self::coordinatesOf($property),
            registrationNumber: $property->registration_number,
            registrationNumberLabel: $profile->registrationNumberLabel(),
            tin: $property->tin,
            tinLabel: $profile->tinLabel(),
            logoUrl: $logo === null ? null : route('settings.logo', ['property' => $property->code, 'v' => $logo->id], absolute: false),
            printedLicences: array_values($property->licences()->ordered()->where('show_on_documents', true)->get()
                ->map(fn (PropertyLicence $licence): string => $licence->issuer.' '.$licence->number)
                ->all()),
        );
    }

    /**
     * The saved location as "lat, lng", the way the Coordinates field shows it.
     */
    public static function coordinatesOf(Property $property): ?string
    {
        return $property->latitude === null || $property->longitude === null ? null : (float) $property->latitude.', '.(float) $property->longitude;
    }
}
