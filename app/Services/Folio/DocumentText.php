<?php

namespace App\Services\Folio;

/**
 * Words the texts of a proforma for its columns: the parts the app joins with " · " read with commas instead. The
 * ledger keeps its own text, and the invoices still print it. See docs/12-reservations/08-booking-summary.md#layout.
 */
final class DocumentText
{
    private const ROOM_PREFIX = 'Room · ';

    /** "Room 103 · Tan Wei Ming" as "Room 103, Tan Wei Ming". */
    public static function plain(string $text): string
    {
        return str_replace(' · ', ', ', $text);
    }

    /** A charge line. A room night, "Room · Best flexible", is named by its rate plan alone. */
    public static function charge(string $description): string
    {
        return self::plain(str_starts_with($description, self::ROOM_PREFIX) ? substr($description, strlen(self::ROOM_PREFIX)) : $description);
    }

    /**
     * A long text as lines of about the same length, because dompdf has no `text-wrap: balance`.
     *
     * @param  int  $width  The most characters on a line.
     * @return list<string>
     */
    public static function balanced(string $text, int $width): array
    {
        $count = count(explode("\n", wordwrap($text, $width)));

        for ($narrow = (int) ceil(strlen($text) / $count); $narrow < $width; $narrow++) {
            $lines = explode("\n", wordwrap($text, $narrow));

            if (count($lines) <= $count) {
                return $lines;
            }
        }

        return explode("\n", wordwrap($text, $width));
    }
}
