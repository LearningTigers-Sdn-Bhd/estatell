<?php

namespace App\Actions\Catalogues;

use App\Models\Property;
use App\Models\TransactionCode;
use App\Models\TransactionCodeVersion;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\Property\PropertyToday;

class RecordTransactionCodeVersion
{
    public function __construct(private CurrentBusinessDate $businessDate, private PropertyToday $today) {}

    /**
     * Record a change of code or name. Call it with the unsaved, changed transaction code, inside the caller's
     * transaction. Does nothing when neither changed.
     *
     * The version takes the business date (today's date before go-live), and a second change on the same date
     * replaces it. The first change of a code also records what it had before, from the date it was made, so the
     * history starts with the original code.
     */
    public function __invoke(?User $actor, TransactionCode $transactionCode): void
    {
        if (! $transactionCode->exists || ! $transactionCode->isDirty(['code', 'name'])) {
            return;
        }

        $property = Property::query()->with('settings')->findOrFail($transactionCode->property_id);
        $date = ($this->businessDate->date($property) ?? $this->today->date($property))->toDateString();
        $createdOn = $transactionCode->created_at?->setTimezone($property->settings->time_zone ?? config('app.timezone'))->toDateString();

        if ($createdOn !== null && $createdOn < $date && ! $transactionCode->versions()->exists()) {
            TransactionCodeVersion::query()->create([
                'property_id' => $transactionCode->property_id,
                'transaction_code_id' => $transactionCode->id,
                'code' => (string) $transactionCode->getOriginal('code'),
                'name' => (string) $transactionCode->getOriginal('name'),
                'effective_from' => $createdOn,
                'changed_by_id' => null,
            ]);
        }

        TransactionCodeVersion::query()->updateOrCreate(
            ['transaction_code_id' => $transactionCode->id, 'effective_from' => $date],
            [
                'property_id' => $transactionCode->property_id,
                'code' => $transactionCode->code,
                'name' => $transactionCode->name,
                'changed_by_id' => $actor?->id,
            ],
        );
    }
}
