<?php

namespace App\Enums;

/**
 * When the visitor wants to go live. The NoddingGate form posts the same values. See docs/01-platform/08-contact-enquiries.md.
 */
enum ContactEnquiryTimeline: string
{
    case Asap = 'asap';
    case OneToThreeMonths = 'one_to_three_months';
    case ThreeToSixMonths = 'three_to_six_months';
    case Later = 'later';
    case Exploring = 'exploring';

    public function label(): string
    {
        return match ($this) {
            self::Asap => __('As soon as possible'),
            self::OneToThreeMonths => __('In 1 to 3 months'),
            self::ThreeToSixMonths => __('In 3 to 6 months'),
            self::Later => __('Later than 6 months'),
            self::Exploring => __('Just exploring'),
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
