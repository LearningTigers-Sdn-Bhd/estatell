<?php

namespace App\Enums;

enum PosPromotionKind: string
{
    case HappyHour = 'happy_hour';
    case Bogo = 'bogo';
    case SpendThreshold = 'spend_threshold';
    case PromoCode = 'promo_code';

    public function label(): string
    {
        return match ($this) {
            self::HappyHour => __('Happy Hour / Time-based'),
            self::Bogo => __('BOGO / Bundle'),
            self::SpendThreshold => __('Spend threshold'),
            self::PromoCode => __('Promo / Coupon code'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::HappyHour => 'warning',
            self::Bogo => 'success',
            self::SpendThreshold => 'neutral',
            self::PromoCode => 'neutral',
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
