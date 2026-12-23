<?php

namespace App\Enums;

/**
 * The kind of place an enquiry is about. It is wider than PropertyType, which only lists what a property in Estatell can be. The NoddingGate form posts the same values. See docs/01-platform/08-contact-enquiries.md.
 */
enum ContactEnquiryPropertyType: string
{
    case Homestay = 'homestay';
    case Apartment = 'apartment';
    case Villa = 'villa';
    case Guesthouse = 'guesthouse';
    case ServicedApartment = 'serviced_apartment';
    case Hotel = 'hotel';
    case Resort = 'resort';
    case Hostel = 'hostel';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Homestay => __('Homestay'),
            self::Apartment => __('Apartment or condo'),
            self::Villa => __('Villa or holiday home'),
            self::Guesthouse => __('Guesthouse'),
            self::ServicedApartment => __('Serviced apartment'),
            self::Hotel => __('Hotel'),
            self::Resort => __('Resort'),
            self::Hostel => __('Hostel'),
            self::Other => __('Other'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => ['value' => $case->value, 'label' => $case->label()],
            self::cases(),
        );
    }
}
