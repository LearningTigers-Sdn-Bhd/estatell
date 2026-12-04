<?php

namespace App\Data\OwnerStatements;

use App\Data\Shared\BadgeData;
use App\Enums\OwnerPaymentMethod;
use App\Enums\OwnerPaymentStatus;
use App\Models\OwnerPayment;
use Spatie\LaravelData\Data;

class OwnerPaymentData extends Data
{
    /**
     * @param  array{bank_name: string, account_name: string, account_number: string|null}|null  $bank
     */
    public function __construct(
        public OwnerPaymentStatus $status,
        public BadgeData $badge,
        public ?string $amount,
        public ?string $paidOn,
        public ?OwnerPaymentMethod $method,
        public ?string $methodLabel,
        public ?string $reference,
        public ?string $note,
        public ?array $bank,
        public ?string $recordedBy,
    ) {}

    public static function fromModel(OwnerPayment $payment): self
    {
        return new self(
            status: $payment->status,
            badge: new BadgeData($payment->status->value, $payment->status->label(), $payment->status->tone()),
            amount: $payment->amount,
            paidOn: $payment->paid_on?->toDateString(),
            method: $payment->method,
            methodLabel: $payment->method?->label(),
            reference: $payment->reference,
            note: $payment->note,
            bank: $payment->bank_snapshot,
            recordedBy: $payment->recorder?->name,
        );
    }
}
