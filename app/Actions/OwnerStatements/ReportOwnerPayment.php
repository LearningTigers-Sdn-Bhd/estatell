<?php

namespace App\Actions\OwnerStatements;

use App\Enums\OwnerPaymentStatus;
use App\Models\OwnerPayment;
use App\Models\OwnerStatement;
use App\Models\UnitOwner;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatementRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * An owner who owes the operator says they paid. It only records a claim (Awaiting confirmation): the operator checks
 * their bank and sets Paid. A claim can be sent again to correct it until the operator moves it on.
 */
class ReportOwnerPayment
{
    /** Only an issued statement the owner owes, and only while the operator has not moved the payment on. */
    public static function allowed(?OwnerStatement $statement, ?OwnerPaymentStatus $status): bool
    {
        return $statement !== null && str_starts_with($statement->owner_amount, '-') && OwnerPaymentStatus::ownerCanReport($status);
    }

    /**
     * @param  array{amount: string, paid_on: string, reference: string|null}  $data
     * @return string|null why it was refused, null when saved
     */
    public function __invoke(User $actor, UnitOwner $owner, CarbonImmutable $month, array $data): ?string
    {
        $statement = OwnerStatementRows::latestIssued($owner->property, $owner, $month);

        return DB::transaction(function () use ($actor, $owner, $month, $data, $statement): ?string {
            $payment = OwnerPayment::query()->where('property_id', $owner->property_id)->where('unit_owner_id', $owner->id)
                ->where('month', $month->toDateString())->lockForUpdate()->first()
                ?? new OwnerPayment(['property_id' => $owner->property_id, 'unit_owner_id' => $owner->id, 'month' => $month->toDateString()]);

            if (! self::allowed($statement, $payment->exists ? $payment->status : null)) {
                return __('Your operator is already handling this payment.');
            }

            $payment->fill([
                'status' => OwnerPaymentStatus::Reported,
                'amount' => $data['amount'],
                'paid_on' => $data['paid_on'],
                'reference' => $data['reference'],
                'recorded_by' => $actor->id,
            ])->save();

            activity()->performedOn($owner)->causedBy($actor)->event('owner-payment.reported')
                ->withProperties(['month' => $month->format('Y-m'), 'amount' => $payment->amount, 'reference' => $payment->reference])
                ->log(__('Owner reported a payment'));

            return null;
        });
    }
}
