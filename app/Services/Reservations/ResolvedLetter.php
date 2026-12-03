<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use App\Models\ReservationConfirmationLetter;
use App\Models\ReservationUnit;
use App\Models\TermsDocument;
use Illuminate\Support\Collection;

/**
 * The confirmation letter of one reservation: the live units it confirms, the letter text in the chosen language,
 * and every language it can print in, the chosen one first. The text is the booking's own edit when it has one in that
 * language, else the latest published version. `body` is null when there is neither (the letter then prints the Your
 * booking details only), or when only the languages were asked for.
 */
final readonly class ResolvedLetter
{
    /**
     * @param  Collection<int, ReservationUnit>  $units  the live units, in booking order
     * @param  list<Locale>  $locales
     * @param  ReservationConfirmationLetter|null  $edit  staff edits for this booking in this language
     * @param  TermsDocument|null  $document  the letter the text comes from
     */
    public function __construct(
        public Collection $units,
        public Locale $locale,
        public ?string $body,
        public array $locales,
        public ?ReservationConfirmationLetter $edit = null,
        public ?TermsDocument $document = null,
    ) {}
}
