<?php

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * What a property calls its booking summary. A fixed list, so the document can never be titled "Invoice" or
 * "Tax invoice": "Not a tax invoice" always prints under it. See docs/12-reservations/08-booking-summary.md#settings.
 */
enum BookingSummaryTitle: string
{
    case BookingSummary = 'booking_summary';
    case ProformaInvoice = 'proforma_invoice';
    case ReservationSummary = 'reservation_summary';

    public function label(): string
    {
        return match ($this) {
            self::BookingSummary => __('Booking summary'),
            self::ProformaInvoice => __('Proforma invoice'),
            self::ReservationSummary => __('Reservation summary'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::BookingSummary => __('The default. Plain for guests and agents.'),
            self::ProformaInvoice => __('For companies and agents that pay before arrival.'),
            self::ReservationSummary => __('For hotels that call bookings reservations.'),
        };
    }

    /** The PDF file name: "proforma-invoice-WA1-0142.pdf". */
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
