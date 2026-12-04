<?php

namespace App\Services\Registration;

use App\Enums\RegistrationCardHeader;
use App\Models\Property;
use App\Services\Property\PrintedPdf;

/**
 * Renders a card document to PDF bytes in the document's language, with the property's Print configuration. It writes nothing but dompdf's font cache in `storage/fonts`.
 */
class RegistrationCardPdf
{
    public function __construct(private PrintedPdf $printedPdf) {}

    public function render(Property $property, RegistrationCardDocument $document): string
    {
        $previous = app()->getLocale();
        app()->setLocale($document->locale->value);

        try {
            return $this->printedPdf->make($property, 'pdf.registration-card', [
                'document' => $document,
                'header' => $property->settings->registration_card_header ?? RegistrationCardHeader::Compact,
            ])->output();
        } finally {
            app()->setLocale($previous);
        }
    }
}
