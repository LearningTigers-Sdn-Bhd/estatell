<?php

namespace App\Actions\Packages;

use App\Enums\ArInvoiceStatus;
use App\Enums\PermissionEnum;
use App\Models\ArInvoice;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Packages\TripInvoicing;
use App\Services\Packages\TripLodges;
use Illuminate\Support\Facades\DB;

class ReopenTripInvoice
{
    public function __construct(private TripInvoicing $tripInvoicing, private TripLodges $tripLodges) {}

    /**
     * Reopen the trip invoice so its folios can reopen and change. The number stays on the trip, so issuing it again
     * uses the same number. The actor needs `folio.reopen` at the trip lodge. Refused, writing nothing, when the
     * reservation is in no trip, the invoice is not issued, the agent's AR invoice of the trip is not Void (`trip_has_ar_invoice`: issue a
     * credit note, as for a folio with an AR invoice), or the actor has no access. Logs `trip.invoice_reopened`
     * on the lead reservation. See docs/09-packages/04-cross-property-packages.md#trip-invoice.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation): TripInvoiceResult
    {
        $found = $this->tripInvoicing->tripOf($reservation);

        if ($found === null) {
            return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_NOT_IN_TRIP);
        }

        $tripLodge = $found->property()->firstOrFail();

        if (! $this->tripLodges->allows($actor, $property, $tripLodge, PermissionEnum::FolioReopen)) {
            return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_ACCESS_DENIED, lodgeName: $tripLodge->name);
        }

        return DB::transaction(function () use ($actor, $found): TripInvoiceResult {
            $trip = Trip::query()->lockForUpdate()->findOrFail($found->id);

            if ($trip->invoiced_at === null) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_NOT_ISSUED);
            }

            if ($trip->ar_invoice_id !== null && ArInvoice::query()->whereKey($trip->ar_invoice_id)->where('status', '<>', ArInvoiceStatus::Void)->exists()) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_HAS_AR_INVOICE);
            }

            $trip->forceFill(['invoiced_at' => null, 'invoiced_by' => null])->save();

            activity()
                ->performedOn($trip->leadReservation()->firstOrFail())
                ->causedBy($actor)
                ->event('trip.invoice_reopened')
                ->withProperties(['property_id' => $trip->property_id, 'trip_id' => $trip->id, 'invoice_number' => $trip->invoice_number])
                ->log('Trip invoice reopened');

            return TripInvoiceResult::done($trip);
        });
    }
}
