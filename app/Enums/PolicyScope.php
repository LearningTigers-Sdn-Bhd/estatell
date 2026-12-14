<?php

namespace App\Enums;

/**
 * Which nights a room revenue policy charges. Nightly is for no-show only: each night the guest misses is charged on
 * its own, and the rest of the stay stays held until the guest arrives or the last night passes.
 */
enum PolicyScope: string
{
    case FirstNight = 'first_night';
    case WholeStay = 'whole_stay';
    case UnusedNights = 'unused_nights';
    case OneCharge = 'one_charge';
    case Nightly = 'nightly';

    public function label(): string
    {
        return match ($this) {
            self::FirstNight => __('First night'),
            self::WholeStay => __('Whole stay'),
            self::UnusedNights => __('Unused nights'),
            self::OneCharge => __('One charge'),
            self::Nightly => __('Nightly'),
        };
    }

    /**
     * The scopes a policy code accepts. A code that is not a policy accepts none.
     *
     * @return list<self>
     */
    public static function allowedFor(SystemTransactionCode $code): array
    {
        return match ($code) {
            SystemTransactionCode::NoShowRevenue => [self::Nightly, self::WholeStay],
            SystemTransactionCode::CancellationRevenue => [self::FirstNight, self::WholeStay],
            SystemTransactionCode::EarlyDepartureRevenue => [self::UnusedNights],
            SystemTransactionCode::LateCheckoutRevenue => [self::OneCharge],
            default => [],
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
