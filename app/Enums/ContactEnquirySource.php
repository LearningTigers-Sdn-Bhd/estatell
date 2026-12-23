<?php

namespace App\Enums;

/**
 * The website an enquiry was sent from. The server sets it, never the visitor. See docs/01-platform/08-contact-enquiries.md.
 */
enum ContactEnquirySource: string
{
    case Estatell = 'estatell';
    case NoddingGate = 'noddinggate';

    public function label(): string
    {
        return match ($this) {
            self::Estatell => __('Estatell'),
            self::NoddingGate => __('NoddingGate'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Estatell => Tone::Success,
            self::NoddingGate => Tone::Info,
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
