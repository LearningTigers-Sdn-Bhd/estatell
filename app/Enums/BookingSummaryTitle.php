<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * What a property calls its booking summary. A fixed list, so the document can never be titled "Invoice" or
 * "Tax invoice": "Not a tax invoice" always prints under it. See docs/12-reservations/08-booking-summary.md#settings.
 */
enum BookingSummaryTitle: string
{
    case ProformaInvoice = 'proforma_invoice';
    case BookingSummary = 'booking_summary';
    case ReservationSummary = 'reservation_summary';

    public function label(): string
    {
        return match ($this) {
            self::ProformaInvoice => __('Proforma invoice'),
            self::BookingSummary => __('Booking summary'),
            self::ReservationSummary => __('Reservation summary'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ProformaInvoice => __('The default. For guests, companies and agents that pay before arrival.'),
            self::BookingSummary => __('Plain for guests and agents.'),
            self::ReservationSummary => __('For hotels that call bookings reservations.'),
        };
    }

    /** The file name: "proforma-invoice-WA1-0142.pdf", or ".xlsx" for the Excel download. */
    public function fileName(string $reference, string $extension = 'pdf'): string
    {
        return Str::slug($this->label()).'-'.$reference.'.'.$extension;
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
