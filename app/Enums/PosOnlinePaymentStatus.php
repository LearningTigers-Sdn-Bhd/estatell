<?php

namespace App\Enums;

enum PosOnlinePaymentStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Expired = 'expired';
    case Unapplied = 'unapplied';
    case Resolved = 'resolved';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting for payment'),
            self::Paid => __('Paid'),
            self::Failed => __('Failed'),
            self::Expired => __('Expired'),
            self::Unapplied => __('Paid, not applied to a bill'),
            self::Resolved => __('Handled'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Expired => 'neutral',
            self::Unapplied => 'danger',
            self::Resolved => 'neutral',
        };
    }
}
