<?php

namespace App\Actions\OwnerStatements;

use App\Enums\BookingSourceType;
use App\Models\BookingSource;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SetOtaCommission
{
    public function __invoke(User $actor, Property $property, BookingSource $source, string $percent): bool
    {
        if (Validator::make(['percent' => $percent], ['percent' => ['required', 'decimal:0,2', 'min:0', 'max:100']])->fails()) {
            return false;
        }

        return DB::transaction(function () use ($actor, $property, $source, $percent): bool {
            $bookingSource = $property->bookingSources()
                ->where('type', BookingSourceType::Ota)
                ->lockForUpdate()
                ->find($source->id);

            if ($bookingSource === null) {
                return false;
            }

            $bookingSource->update(['ota_commission_percent' => $percent]);

            activity()->performedOn($bookingSource)->causedBy($actor)->event('owner-statement.ota-commission-set')
                ->withProperties(['property_id' => $property->id, 'ota_commission_percent' => $bookingSource->ota_commission_percent])
                ->log(__('OTA commission set'));

            return true;
        });
    }
}
