<?php

namespace App\Services\OwnerStatements;

use App\Data\OwnerStatements\OwnerBankAccountData;
use App\Data\OwnerStatements\OwnerBankChangeData;
use App\Data\OwnerStatements\OwnerPaymentData;
use App\Models\OwnerPayment;
use App\Models\UnitOwner;
use App\Models\UnitOwnerBankAccount;
use App\Models\User;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/** What the staff and owner pages show about an owner's bank details and payments. */
class OwnerPayouts
{
    /** `$full` false hides all but the last four characters of the number, for staff who only view statements. */
    public static function bank(UnitOwner $owner, bool $full = true): ?OwnerBankAccountData
    {
        $account = $owner->bankAccount;

        if ($account === null) {
            return null;
        }

        $data = OwnerBankAccountData::fromModel($account);
        $data->accountNumber = $full ? $data->accountNumber : (string) UnitOwnerBankAccount::mask($data->accountNumber);

        return $data;
    }

    /** @return list<OwnerBankChangeData> the latest changes first */
    public static function bankHistory(UnitOwner $owner, int $limit = 10): array
    {
        return self::bankHistories([$owner->id], $limit)[$owner->id] ?? [];
    }

    /**
     * One query for many owners.
     *
     * @param  array<int, int>  $ownerIds
     * @return array<int, list<OwnerBankChangeData>> by owner id, the latest changes first
     */
    public static function bankHistories(array $ownerIds, int $limit = 5): array
    {
        $byOwner = [];
        $activities = Activity::query()
            ->where('subject_type', (new UnitOwner)->getMorphClass())->whereIn('subject_id', $ownerIds)
            ->where('event', 'unit-owner.bank-account-changed')
            ->with('causer:id,name')->latest('id')->get();

        foreach ($activities as $activity) {
            $owner = (int) $activity->subject_id;
            if (count($byOwner[$owner] ?? []) >= $limit) {
                continue;
            }
            $byOwner[$owner][] = new OwnerBankChangeData(
                at: $activity->created_at->toIso8601String(),
                by: $activity->getProperty('by') === 'owner' ? 'owner' : 'operator',
                userName: $activity->causer instanceof User ? $activity->causer->name : null,
                changes: $activity->getProperty('changes') ?? [],
            );
        }

        return $byOwner;
    }

    /** @return array<string, OwnerPaymentData> by month, `Y-m` */
    public static function payments(UnitOwner $owner): array
    {
        $byMonth = [];
        $payments = OwnerPayment::query()->where('unit_owner_id', $owner->id)->where('property_id', $owner->property_id)
            ->with('recorder:id,name')->get();

        foreach ($payments as $payment) {
            $byMonth[$payment->month->format('Y-m')] = OwnerPaymentData::fromModel($payment);
        }

        return $byMonth;
    }

    public static function payment(UnitOwner $owner, CarbonImmutable $month): ?OwnerPaymentData
    {
        $payment = OwnerPayment::query()->where('unit_owner_id', $owner->id)->where('property_id', $owner->property_id)
            ->where('month', $month->startOfMonth()->toDateString())->with('recorder:id,name')->first();

        return $payment === null ? null : OwnerPaymentData::fromModel($payment);
    }
}
