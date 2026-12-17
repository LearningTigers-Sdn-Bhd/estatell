<?php

namespace App\Enums;

/**
 * The part a reservation plays in a trip: the package seller holds the package price; a partner lodge hosts some
 * package nights at RM 0.00; a stay is paid on its own lodge's rate plan. See
 * docs/09-packages/04-cross-property-packages.md.
 */
enum PackageStayRole: string
{
    case Seller = 'seller';
    case Partner = 'partner';
    case Stay = 'stay';

    public function label(): string
    {
        return match ($this) {
            self::Seller => __('Package seller'),
            self::Partner => __('Part of package'),
            self::Stay => __('Part of trip'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Seller => Tone::Info,
            self::Partner, self::Stay => Tone::Neutral,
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
