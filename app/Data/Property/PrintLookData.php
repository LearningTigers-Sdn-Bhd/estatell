<?php

namespace App\Data\Property;

use App\Enums\PdfFontSize;
use App\Models\Property;
use App\Services\Property\PrintProfile;
use Spatie\LaravelData\Data;

/**
 * The Print configuration of the property, for the browser previews of the confirmation letter and the registration card. Like
 * the PDF, it holds only the lines that are switched on. Only the preview sheets get the logo; the Settings previews leave
 * it out.
 */
class PrintLookData extends Data
{
    /**
     * @param  list<string>  $addressLines
     * @param  list<string>  $contactLines
     * @param  list<string>  $registrationLines
     */
    public function __construct(
        public string $headingFamily,
        public string $bodyFamily,
        public PdfFontSize $fontSize,
        public ?string $legalName,
        public array $addressLines,
        public array $contactLines,
        public array $registrationLines,
        public ?string $footerText,
        public ?string $logoUrl,
    ) {}

    public static function forProperty(Property $property, bool $withLogo = false): self
    {
        $logo = $withLogo && $property->printSetting->show_logo ? $property->getFirstMedia(Property::LOGO) : null;
        $print = app(PrintProfile::class)->for($property, withLogo: false);

        return new self(
            headingFamily: $print->font->headingFamily(),
            bodyFamily: $print->font->bodyFamily(),
            fontSize: $print->fontSize,
            legalName: $print->legalName,
            addressLines: $print->addressLines,
            contactLines: $print->contactLines,
            registrationLines: $print->registrationLines,
            footerText: $print->footerText,
            logoUrl: $logo === null ? null : route('property.logo', ['property' => $property->code, 'v' => $logo->id], absolute: false),
        );
    }
}
