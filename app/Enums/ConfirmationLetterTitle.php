<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * What a property calls its confirmation letter. See docs/12-reservations/17-confirmation-letter.md#data-model.
 */
enum ConfirmationLetterTitle: string
{
    case ConfirmationLetter = 'confirmation_letter';
    case BookingConfirmation = 'booking_confirmation';
    case ReservationConfirmation = 'reservation_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::ConfirmationLetter => __('Confirmation letter'),
            self::BookingConfirmation => __('Booking confirmation'),
            self::ReservationConfirmation => __('Reservation confirmation'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ConfirmationLetter => __('The default. A formal letter for every guest.'),
            self::BookingConfirmation => __('Plain for every guest.'),
            self::ReservationConfirmation => __('For hotels that call bookings reservations.'),
        };
    }

    /** The PDF file name: "confirmation-letter-WA1-0142.pdf". */
    public function fileName(string $reference): string
    {
        return Str::slug($this->label()).'-'.$reference.'.pdf';
    }

    /**
     * @return list<array{value: string, label: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => [
            'value' => $case->value,
            'label' => $case->label(),
            'description' => $case->description(),
        ], self::cases());
    }
}
