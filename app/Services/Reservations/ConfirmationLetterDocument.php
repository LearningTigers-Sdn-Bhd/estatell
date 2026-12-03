<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use Carbon\CarbonImmutable;

/**
 * What the confirmation letter PDF prints, already in the letter's language. `textBefore` and `textAfter` are the
 * letter text split where `{{booking_details}}` is; without that line the whole text is `textBefore`, so the Your
 * booking details follow it. See docs/12-reservations/17-confirmation-letter.md#content.
 */
final readonly class ConfirmationLetterDocument
{
    /**
     * @param  list<string>  $recipient  the name, then the address lines; empty when the Recipient block is hidden
     * @param  list<array{block: string, label: string, lines: list<string>}>  $bookingRows  the booking details, in Layout order
     * @param  list<array{block: string, heading: string, lines: list<string>}>  $footer  the footer blocks, in Layout order
     */
    public function __construct(
        public string $title,
        public string $fileName,
        public string $reference,
        public CarbonImmutable $date,
        public Locale $locale,
        public array $recipient,
        public string $textBefore,
        public string $textAfter,
        public array $bookingRows,
        public array $footer,
    ) {}
}
