<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use App\Models\RegistrationCardTerms;
use App\Models\ReservationUnit;
use Illuminate\Support\Collection;

/**
 * The confirmation letter of one reservation: the live units it confirms, the letter text in the chosen language,
 * and every language the letter is published in, the chosen one first. `text` is null when the property has no
 * published letter yet (the letter then prints the Your booking box only), or when only the languages were asked for.
 */
final readonly class ResolvedLetter
{
    /**
     * @param  Collection<int, ReservationUnit>  $units  the live units, in booking order
     * @param  list<Locale>  $locales
     */
    public function __construct(
        public Collection $units,
        public Locale $locale,
        public ?RegistrationCardTerms $text,
        public array $locales,
    ) {}
}
