<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\Property\PrintedPdf;
use Closure;

/**
 * Renders the confirmation letter to PDF bytes in the letter's language: the app locale is the letter's while the
 * letter is built and drawn, then put back. It writes nothing but dompdf's font cache.
 * See docs/12-reservations/17-confirmation-letter.md#route-and-entry.
 */
class ConfirmationLetterPdf
{
    public function __construct(
        private ConfirmationLetterResolver $resolver,
        private ConfirmationLetterBuilder $builder,
        private PrintedPdf $printedPdf,
    ) {}

    /**
     * Null when the reservation has no live unit.
     *
     * @return array{document: ConfirmationLetterDocument, pdf: string}|null
     */
    public function forReservation(Property $property, Reservation $reservation, ?Locale $requested = null): ?array
    {
        $letter = $this->resolver->resolve($property, $reservation, $requested);

        if ($letter === null) {
            return null;
        }

        return $this->inLocale($letter->locale, fn (): array => $this->render($property, $this->builder->for($property, $reservation, $letter)));
    }

    /**
     * @return array{document: ConfirmationLetterDocument, pdf: string}
     */
    public function sample(Property $property, Locale $locale): array
    {
        return $this->inLocale($locale, fn (): array => $this->render($property, $this->builder->sample($property, $locale)));
    }

    /**
     * @return array{document: ConfirmationLetterDocument, pdf: string}
     */
    private function render(Property $property, ConfirmationLetterDocument $document): array
    {
        return [
            'document' => $document,
            'pdf' => $this->printedPdf->make($property, 'pdf.confirmation-letter', ['letter' => $document])->output(),
        ];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inLocale(Locale $locale, Closure $callback): mixed
    {
        $previous = app()->getLocale();
        app()->setLocale($locale->value);

        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }
}
