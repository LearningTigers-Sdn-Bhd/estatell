<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * The dates the Channel Manager dashboard counts bookings in. A quarter is the one of this year, or of last year
 * while this year's has not started. See docs/21-channels/08-channel-manager-pages.md.
 */
enum ChannelDashboardPeriod: string
{
    case Last7Days = '7d';
    case Last14Days = '14d';
    case Last30Days = '30d';
    case Last90Days = '90d';
    case FirstQuarter = 'q1';
    case SecondQuarter = 'q2';
    case ThirdQuarter = 'q3';
    case FourthQuarter = 'q4';
    case ThisYear = 'year';

    public function label(): string
    {
        return match ($this) {
            self::Last7Days => __('Last 7 days'),
            self::Last14Days => __('Last 14 days'),
            self::Last30Days => __('Last 30 days'),
            self::Last90Days => __('Last 90 days'),
            self::FirstQuarter => __('1st quarter'),
            self::SecondQuarter => __('2nd quarter'),
            self::ThirdQuarter => __('3rd quarter'),
            self::FourthQuarter => __('4th quarter'),
            self::ThisYear => __('This year'),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $period): array => ['value' => $period->value, 'label' => $period->label()], self::cases());
    }

    /**
     * The first and last day of the period, as seen on `$today`. The last day is never after today.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(CarbonImmutable $today): array
    {
        $today = $today->startOfDay();

        return match ($this) {
            self::Last7Days, self::Last14Days, self::Last30Days, self::Last90Days => [$today->subDays($this->days() - 1), $today],
            self::ThisYear => [$today->startOfYear(), $today],
            default => $this->quarter($today),
        };
    }

    private function days(): int
    {
        return (int) rtrim($this->value, 'd');
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function quarter(CarbonImmutable $today): array
    {
        $number = (int) ltrim($this->value, 'q');
        $first = $today->startOfYear()->addMonths(3 * ($number - 1));

        if ($first->isAfter($today)) {
            $first = $first->subYear();
        }

        return [$first, $first->endOfQuarter()->startOfDay()->min($today)];
    }
}
