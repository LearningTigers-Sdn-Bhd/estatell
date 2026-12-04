<?php

namespace App\Actions\OwnerStatements;

use App\Enums\OwnerPaymentStatus;
use App\Models\OwnerPayment;
use App\Models\UnitOwner;
use App\Models\UnitOwnerBankAccount;
use App\Models\User;
use App\Services\OwnerStatements\OwnerStatementRows;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records or updates the operator's payment of an owner's month. Only a month with an issued statement can be paid.
 * Paid and Partially paid keep a snapshot of the bank the money went to.
 */
class RecordOwnerPayment
{
    /**
     * @param  array{status: string, amount: string|null, paid_on: string|null, method: string|null, reference: string|null, note: string|null}  $data
     * @return string|null why it was refused, null when saved
     */
    public function __invoke(User $actor, UnitOwner $owner, CarbonImmutable $month, array $data): ?string
    {
        if (OwnerStatementRows::latestIssued($owner->property, $owner, $month) === null) {
            return __('Issue the statement before recording a payment.');
        }

        DB::transaction(function () use ($actor, $owner, $month, $data): void {
            $payment = OwnerPayment::query()->firstOrNew(['property_id' => $owner->property_id, 'unit_owner_id' => $owner->id, 'month' => $month->toDateString()]);
            $status = OwnerPaymentStatus::from($data['status']);
            $bank = $owner->bankAccount;

            $payment->fill([
                'status' => $status,
                'amount' => $data['amount'],
                'paid_on' => $data['paid_on'],
                'method' => $data['method'],
                'reference' => $data['reference'],
                'note' => $data['note'],
                'recorded_by' => $actor->id,
                ...($status->isPayment() && $bank !== null ? ['bank_snapshot' => [
                    'bank_name' => $bank->bank_name,
                    'account_name' => $bank->account_name,
                    'account_number' => UnitOwnerBankAccount::mask($bank->account_number),
                ]] : []),
            ])->save();

            activity()->performedOn($owner)->causedBy($actor)->event('owner-payment.recorded')
                ->withProperties(['month' => $month->format('Y-m'), 'status' => $status->value, 'amount' => $payment->amount, 'reference' => $payment->reference])
                ->log(__('Owner payment recorded'));
        });

        return null;
    }
}
