<?php

namespace App\Data\Property;

use App\Enums\PdfFontSize;
use App\Models\Property;
use App\Services\Property\PrintProfile;
use Spatie\LaravelData\Data;

/**
 * The Print design of the property, for the browser previews of the confirmation letter and the registration card. Like
 * the PDF, it holds only the lines that are switched on. The logo is left out, as in the other previews.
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
    ) {}

    public static function forProperty(Property $property): self
    {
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
        );
    }
}
