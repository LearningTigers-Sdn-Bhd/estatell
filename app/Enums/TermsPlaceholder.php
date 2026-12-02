<?php

namespace App\Enums;

/**
 * The names a terms text may use as `{{name}}`. They are filled when the terms are shown or signed.
 */
enum TermsPlaceholder: string
{
    case PropertyName = 'property_name';
    case CheckInTime = 'check_in_time';
    case CheckOutTime = 'check_out_time';
    case SecurityDeposit = 'security_deposit';
    case TourismTaxRate = 'tourism_tax_rate';
    case GuestName = 'guest_name';
    case Reference = 'reference';
    case ArrivalDate = 'arrival_date';
    case DepartureDate = 'departure_date';
    case Nights = 'nights';
    case BookingDetails = 'booking_details';

    public function label(): string
    {
        return match ($this) {
            self::PropertyName => __('Property name'),
            self::CheckInTime => __('Check-in time'),
            self::CheckOutTime => __('Check-out time'),
            self::SecurityDeposit => __('Security deposit'),
            self::TourismTaxRate => __('Tourism tax'),
            self::GuestName => __('Guest name'),
            self::Reference => __('Booking reference'),
            self::ArrivalDate => __('Arrival date'),
            self::DepartureDate => __('Departure date'),
            self::Nights => __('Nights'),
            self::BookingDetails => __('Booking details'),
        };
    }

    public function token(): string
    {
        return '{{'.$this->value.'}}';
    }

    /**
     * The placeholders a document of this kind may use.
     *
     * @return list<self>
     */
    public static function forKind(TermsDocumentKind $kind): array
    {
        return match ($kind) {
            TermsDocumentKind::RegistrationTerms => [self::PropertyName, self::CheckInTime, self::CheckOutTime, self::SecurityDeposit, self::TourismTaxRate],
            TermsDocumentKind::ConfirmationLetter => self::cases(),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $placeholder): array => ['value' => $placeholder->value, 'label' => $placeholder->label()],
            self::cases(),
        );
    }
}
