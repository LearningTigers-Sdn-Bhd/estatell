<?php

namespace App\Services\Notifications;

use App\Enums\GuestEmail;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Services\Reservations\BookingSummary;

/**
 * The values of the placeholders every booking email shares ({@see GuestEmail::placeholders()}), from the
 * reservation. `{total}` reads the booking summary, so it is worked out only when the text uses it, and it stays empty
 * when a company pays. See docs/38-guest-emails/02-emails.md#placeholders.
 */
class BookingEmailValues
{
    private const string DATE_FORMAT = 'j M Y';

    public function __construct(private BookingSummary $bookingSummary) {}

    /**
     * @param  string  $guestName  The name of the guest the email goes to.
     * @param  string  $text  The subject and message, to see which placeholders are used.
     * @return array<string, string>
     */
    public function for(Property $property, Reservation $reservation, string $guestName, ?string $manageUrl, string $text): array
    {
        $reservation->loadMissing(['booker', 'units']);
        $arrival = $reservation->units->min(fn (ReservationUnit $unit) => $unit->arrival_date);
        $departure = $reservation->units->max(fn (ReservationUnit $unit) => $unit->departure_date);
        $total = $reservation->company_id === null && str_contains($text, '{total}')
            ? $this->bookingSummary->for($property, $reservation)->total()
            : null;

        return [
            'guest_name' => $guestName,
            'booker_name' => (string) $reservation->booker?->full_name,
            'short_code' => $reservation->short_code,
            'reference' => $reservation->reference,
            'arrival' => $arrival?->format(self::DATE_FORMAT) ?? '',
            'departure' => $departure?->format(self::DATE_FORMAT) ?? '',
            'nights' => $arrival === null || $departure === null ? '' : (string) (int) $arrival->diffInDays($departure),
            'total' => $total === null ? '' : $this->money($property, $total),
            'manage_link' => (string) $manageUrl,
            ...$this->hotel($property),
        ];
    }

    /**
     * Example values for the preview in Settings › Emails, with the property's own name and phone.
     *
     * @return array<string, string>
     */
    public function example(Property $property): array
    {
        $arrival = now($property->settings->time_zone ?? config('app.timezone'))->startOfDay()->addDays(10);

        return [
            'guest_name' => 'Ali',
            'booker_name' => 'Ali Hassan',
            'short_code' => 'K7P2Q',
            'reference' => 'R-1042',
            'arrival' => $arrival->format(self::DATE_FORMAT),
            'departure' => $arrival->addDays(2)->format(self::DATE_FORMAT),
            'nights' => '2',
            'total' => $this->money($property, '480.00'),
            'balance' => $this->money($property, '320.00'),
            'manage_link' => 'https://booking.estatell.com/manage/example',
            ...$this->hotel($property),
        ];
    }

    /**
     * @return array{hotel_name: string, hotel_phone: string}
     */
    private function hotel(Property $property): array
    {
        return ['hotel_name' => $property->name, 'hotel_phone' => (string) $property->contact_phone];
    }

    /**
     * An amount with the property's currency, as the emails show it: `MYR 480.00`.
     */
    public function money(Property $property, string $amount): string
    {
        return trim($property->settings?->currency->getCurrencyCode().' '.number_format((float) $amount, 2));
    }
}
