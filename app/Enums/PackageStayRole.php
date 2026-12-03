<?php

namespace App\Enums;

/**
 * The part a reservation plays in a cross-property package: the selling lodge holds the price and the folio; a partner
 * lodge hosts some nights at RM 0.00. See docs/09-packages/04-cross-property-packages.md.
 */
enum PackageStayRole: string
{
    case Seller = 'seller';
    case Partner = 'partner';

    public function label(): string
    {
        return match ($this) {
            self::Seller => __('Package seller'),
            self::Partner => __('Part of package'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Seller => Tone::Info,
            self::Partner => Tone::Neutral,
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
