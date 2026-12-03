<?php

namespace App\Enums;

/**
 * What a package's price does when guests drop out after booking: keep what was booked (no refund), or price the guests
 * left at their own pax tier. A guest added is always charged. See docs/09-packages/02-package-prices.md#party-changes.
 */
enum PackageDropOutPricing: string
{
    case KeepPrice = 'keep_price';
    case Reprice = 'reprice';

    public function label(): string
    {
        return match ($this) {
            self::KeepPrice => __('Keep the price (no refund)'),
            self::Reprice => __('Price the guests left at their tier'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $pricing): array => ['value' => $pricing->value, 'label' => $pricing->label()],
            self::cases(),
        );
    }
}
