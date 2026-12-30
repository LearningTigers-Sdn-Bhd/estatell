<?php

namespace App\Data\Guests;

use App\Models\Guest;
use App\Services\Guests\CountryOptions;
use Spatie\LaravelData\Data;

/**
 * A detail that two guests of the same person have with another value, for staff to choose one.
 */
class GuestDifferenceData extends Data
{
    public function __construct(
        public string $detail,
        public string $label,
        public string $here,
        public string $there,
    ) {}

    public static function fromGuests(string $detail, Guest $here, Guest $there): self
    {
        return new self($detail, self::label($detail), self::text($detail, $here), self::text($detail, $there));
    }

    private static function label(string $detail): string
    {
        return match ($detail) {
            'full_name' => __('Name'),
            'phone' => __('Phone'),
            'email' => __('Email'),
            'nationality_code' => __('Nationality'),
            'date_of_birth' => __('Date of birth'),
            'gender' => __('Gender'),
            'preferred_locale' => __('Language'),
            'address' => __('Address'),
            default => __('Tax number'),
        };
    }

    private static function text(string $detail, Guest $guest): string
    {
        $countries = app(CountryOptions::class);

        return (string) match ($detail) {
            'nationality_code' => $countries->name($guest->nationality_code),
            'date_of_birth' => $guest->date_of_birth?->format('j M Y'),
            'gender' => $guest->gender?->label(),
            'preferred_locale' => $guest->preferred_locale?->label(),
            'address' => implode(', ', array_filter([
                $guest->address_line1, $guest->address_line2, trim($guest->postal_code.' '.$guest->city), $guest->state, $countries->name($guest->country_code),
            ], filled(...))),
            default => $guest->getAttribute($detail),
        };
    }
}
