<?php

namespace App\Enums;

/**
 * The department of the person who sends an enquiry. The NoddingGate form posts the same values. See docs/01-platform/08-contact-enquiries.md.
 */
enum ContactEnquiryDepartment: string
{
    case Management = 'management';
    case Operations = 'operations';
    case FrontOffice = 'front_office';
    case SalesMarketing = 'sales_marketing';
    case Finance = 'finance';
    case It = 'it';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Management => __('Owner / management'),
            self::Operations => __('Operations'),
            self::FrontOffice => __('Front office / guest services'),
            self::SalesMarketing => __('Reservations, sales and marketing'),
            self::Finance => __('Finance'),
            self::It => __('IT'),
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
