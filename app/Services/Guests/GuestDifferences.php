<?php

namespace App\Services\Guests;

use App\Models\Guest;
use BackedEnum;
use DateTimeInterface;

/**
 * Compares the shared details of two guests who are the same person, before they are linked. The address is one detail,
 * so a link never mixes the street of one address with the city of another.
 * See docs/11-guests/06-shared-profiles.md#linking-guests-who-already-exist.
 */
class GuestDifferences
{
    /** The value of this property's guest stays. */
    public const string HERE = 'here';

    /** The value of the other property's guest stays. */
    public const string THERE = 'there';

    /** The fields of each detail that staff choose. Together they are `SyncLinkedGuests::FIELDS`. */
    public const array DETAILS = [
        'full_name' => ['full_name'],
        'phone' => ['phone'],
        'email' => ['email'],
        'nationality_code' => ['nationality_code'],
        'date_of_birth' => ['date_of_birth'],
        'gender' => ['gender'],
        'preferred_locale' => ['preferred_locale'],
        'address' => ['address_line1', 'address_line2', 'city', 'state', 'state_code', 'postal_code', 'country_code'],
        'tin' => ['tin'],
    ];

    /**
     * The details that both guests have with another value. A detail that only one of them has is no conflict.
     *
     * @return list<string>
     */
    public function conflicts(Guest $here, Guest $there): array
    {
        return array_keys(array_filter(self::DETAILS, fn (array $fields): bool => array_any($fields, function (string $field) use ($here, $there): bool {
            $ours = $this->comparable($here, $field);
            $theirs = $this->comparable($there, $field);

            return $ours !== null && $theirs !== null && $ours !== $theirs;
        })));
    }

    /**
     * The details both guests get: the chosen side of a conflict, and otherwise the value of the one that has it. Null
     * when a conflict has no choice.
     *
     * @param  array<string, string>  $choices  `HERE` or `THERE` for each conflict.
     * @return array<string, mixed>|null
     */
    public function resolve(Guest $here, Guest $there, array $choices): ?array
    {
        $conflicts = $this->conflicts($here, $there);
        $resolved = [];

        foreach (self::DETAILS as $detail => $fields) {
            $choice = in_array($detail, $conflicts, true) ? ($choices[$detail] ?? null) : self::HERE;

            if ($choice === null) {
                return null;
            }

            foreach ($fields as $field) {
                $resolved[$field] = match (true) {
                    $choice === self::THERE => $there->getAttribute($field),
                    in_array($detail, $conflicts, true) => $here->getAttribute($field),
                    default => filled($here->getAttribute($field)) ? $here->getAttribute($field) : $there->getAttribute($field),
                };
            }
        }

        return $resolved;
    }

    private function comparable(Guest $guest, string $field): ?string
    {
        $value = $guest->getAttribute($field);
        $text = trim((string) match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => $value,
        });

        return $text === '' ? null : ($field === 'email' ? mb_strtolower($text) : $text);
    }
}
