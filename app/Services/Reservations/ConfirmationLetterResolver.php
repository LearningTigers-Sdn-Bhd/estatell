<?php

namespace App\Services\Reservations;

use App\Enums\Locale;
use App\Enums\TermsDocumentKind;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationConfirmationLetter;
use App\Models\ReservationUnit;
use App\Models\TermsDocument;
use Illuminate\Support\Collection;

/**
 * Finds the confirmation letter of a reservation: the letter document, its language, and the booking's own edit or
 * the latest version.
 * See docs/12-reservations/17-confirmation-letter.md#letter-resolution.
 */
class ConfirmationLetterResolver
{
    /**
     * The document is the room type letter when every live unit's room type names the same one, else the property
     * default; a document with no published version falls back to the default. The language is the requested one,
     * else the booker's, else the property default, each only if the letter has it, else the first it has.
     *
     * Returns null when no unit is live (every unit is Cancelled or NoShow): the booking summary is the record then.
     */
    public function resolve(Property $property, Reservation $reservation, ?Locale $requested = null): ?ResolvedLetter
    {
        $units = $reservation->units()
            ->with(['roomType', 'ratePlan.inclusions.chargeItem', 'guests.guest', 'dayUse'])
            ->orderBy('id')
            ->get()
            ->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory())
            ->values();

        if ($units->isEmpty()) {
            return null;
        }

        return $this->pick($property, $reservation, $units, $requested);
    }

    /**
     * The languages the reservation page offers in its menu, the one the letter would print in first. Null when no unit
     * is live; empty when the property has no published letter.
     *
     * @param  Collection<int, ReservationUnit>  $units  every unit of the reservation, with its room type
     * @return list<Locale>|null
     */
    public function locales(Property $property, Reservation $reservation, Collection $units): ?array
    {
        $live = $units->filter(fn (ReservationUnit $unit): bool => $unit->status->holdsInventory())->values();

        return $live->isEmpty() ? null : $this->pick($property, $reservation, $live, null, withText: false)->locales;
    }

    /**
     * The template letter's languages and the languages the booking has its own edit in, together. The booking's edit
     * wins over the template in its language.
     *
     * @param  Collection<int, ReservationUnit>  $units  the live units
     */
    private function pick(Property $property, Reservation $reservation, Collection $units, ?Locale $requested, bool $withText = true): ResolvedLetter
    {
        $reservation->loadMissing('booker');
        $preferences = [$requested, $reservation->booker?->preferred_locale, $property->settings?->default_locale];
        $edits = $reservation->confirmationLetters()->with('termsDocument')->get()
            ->keyBy(fn (ReservationConfirmationLetter $edit): string => $edit->locale->value);
        $template = null;
        $published = [];

        foreach ($this->candidates($property, $units) as $document) {
            $published = $this->localesOf($document);

            if ($published !== []) {
                $template = $document;

                break;
            }
        }

        $offered = array_values(array_filter(
            Locale::cases(),
            fn (Locale $locale): bool => in_array($locale, $published, true) || $edits->has($locale->value),
        ));

        if ($offered === []) {
            return new ResolvedLetter($units, $requested ?? $preferences[1] ?? $preferences[2] ?? Locale::English, null, []);
        }

        $locale = $this->firstAvailable($offered, $preferences);
        $edit = $edits->get($locale->value);
        $body = match (true) {
            ! $withText => null,
            $edit !== null => $edit->body,
            default => $template?->versions()->forLocale($locale)->orderByDesc('version')->first()?->body,
        };

        return new ResolvedLetter(
            $units,
            $locale,
            $body,
            [$locale, ...array_values(array_filter($offered, fn (Locale $other): bool => $other !== $locale))],
            $edit,
            $edit !== null ? $edit->termsDocument : $template,
        );
    }

    /**
     * @param  iterable<ReservationUnit>  $units
     * @return list<TermsDocument>
     */
    private function candidates(Property $property, iterable $units): array
    {
        $letters = $property->termsDocuments()->ofKind(TermsDocumentKind::ConfirmationLetter);
        $named = collect($units)->map(fn (ReservationUnit $unit): ?int => $unit->roomType?->letter_document_id)->unique()->values();
        $documents = [];

        if ($named->count() === 1 && $named->first() !== null) {
            $own = (clone $letters)->find($named->first());

            if ($own !== null) {
                $documents[] = $own;
            }
        }

        $default = (clone $letters)->where('is_default', true)->first();

        if ($default !== null) {
            $documents[] = $default;
        }

        return $documents;
    }

    /**
     * @return list<Locale>
     */
    private function localesOf(TermsDocument $document): array
    {
        $published = $document->versions()->distinct()->pluck('locale')
            ->map(fn (mixed $value): Locale => $value instanceof Locale ? $value : Locale::from($value))
            ->all();

        return array_values(array_filter(Locale::cases(), fn (Locale $locale): bool => in_array($locale, $published, true)));
    }

    /**
     * @param  non-empty-list<Locale>  $available
     * @param  list<Locale|null>  $preferences
     */
    private function firstAvailable(array $available, array $preferences): Locale
    {
        foreach ($preferences as $preference) {
            if ($preference !== null && in_array($preference, $available, true)) {
                return $preference;
            }
        }

        return $available[0];
    }
}
