<?php

namespace App\Enums;

/**
 * Where the payment of one owner statement stands. No payment row means nothing recorded yet, shown as Pending.
 * See docs/37-owner-statements/07-owner-payments.md.
 */
enum OwnerPaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Partial = 'partial';
    case Reported = 'reported';
    case Paid = 'paid';
    case OnHold = 'on_hold';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Processing => __('Processing'),
            self::Partial => __('Partially paid'),
            self::Reported => __('Awaiting confirmation'),
            self::Paid => __('Paid'),
            self::OnHold => __('On hold'),
            self::Failed => __('Failed or returned'),
        };
    }

    public function tone(): Tone
    {
        return match ($this) {
            self::Pending => Tone::Neutral,
            self::Processing, self::Reported => Tone::Info,
            self::Partial, self::OnHold => Tone::Warning,
            self::Paid => Tone::Success,
            self::Failed => Tone::Danger,
        };
    }

    /** Whether money has left the operator, so the date and amount are required. */
    public function isPayment(): bool
    {
        return $this === self::Paid || $this === self::Partial;
    }

    /** Whether an owner who owes can still tell the operator they paid. Reported again corrects the earlier report. */
    public static function ownerCanReport(?self $status): bool
    {
        return $status === null || in_array($status, [self::Pending, self::Failed, self::Reported], true);
    }

    /**
     * The statuses an operator can pick. Awaiting confirmation is set by the owner, so it is only shown while it is the
     * current value.
     *
     * @return list<array{value: string, label: string, hidden?: bool}>
     */
    public static function options(): array
    {
        return array_map(fn (self $status): array => [
            'value' => $status->value,
            'label' => $status->label(),
            ...($status === self::Reported ? ['hidden' => true] : []),
        ], self::cases());
    }
}
