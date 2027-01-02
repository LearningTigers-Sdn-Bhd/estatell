<?php

namespace App\Actions\Packages;

use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\PermissionEnum;
use App\Models\Folio;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripInvoicing;
use App\Services\Packages\TripLodges;
use Illuminate\Support\Facades\DB;

class IssueTripInvoice
{
    public function __construct(
        private TripInvoicing $tripInvoicing,
        private TripLodges $tripLodges,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    /**
     * Issue the one invoice of the reservation's trip, once every folio of the trip is closed. The number comes from the
     * trip lodge's Invoice series; a trip invoice that was reopened keeps its number. The actor needs `folio.close` at
     * the trip lodge (`TripLodges::allows`). The trip row is locked first and a refusal writes and logs nothing:
     * not in a trip, already issued, a folio still open (naming each), a day trip whose tour is not charged yet (`day_trip_uncharged`), no folio at all, or no access. Logs
     * `trip.invoiced` on the lead reservation. See docs/09-packages/04-cross-property-packages.md#trip-invoice.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation): TripInvoiceResult
    {
        $found = $this->tripInvoicing->tripOf($reservation);

        if ($found === null) {
            return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_NOT_IN_TRIP);
        }

        $tripLodge = $found->property()->firstOrFail();

        if (! $this->tripLodges->allows($actor, $property, $tripLodge, PermissionEnum::FolioClose)) {
            return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_ACCESS_DENIED, lodgeName: $tripLodge->name);
        }

        return DB::transaction(function () use ($actor, $found, $tripLodge): TripInvoiceResult {
            $trip = Trip::query()->lockForUpdate()->findOrFail($found->id);

            if ($trip->invoiced_at !== null) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_ALREADY_ISSUED);
            }

            $folios = $this->tripInvoicing->folios($trip);
            $open = array_values($folios->where('status', FolioStatus::Open)
                ->map(fn (Folio $folio): string => $folio->property->name.' · '.$folio->number)
                ->all());

            if ($open !== []) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_FOLIOS_OPEN, $open);
            }

            $uncharged = $this->tripInvoicing->uncharged($folios);

            if ($uncharged !== []) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_DAY_TRIP_UNCHARGED, $uncharged);
            }

            if ($folios->isEmpty()) {
                return TripInvoiceResult::refused(TripInvoiceResult::REFUSAL_NOTHING_TO_INVOICE);
            }

            $trip->forceFill([
                'invoice_number' => $trip->invoice_number ?? ($this->nextDocumentNumber)($tripLodge, DocumentType::Invoice)->reference,
                'invoiced_at' => now(),
                'invoiced_by' => $actor->id,
            ])->save();

            activity()
                ->performedOn($trip->leadReservation()->firstOrFail())
                ->causedBy($actor)
                ->event('trip.invoiced')
                ->withProperties([
                    'property_id' => $trip->property_id,
                    'trip_id' => $trip->id,
                    'invoice_number' => $trip->invoice_number,
                    'folio_ids' => $folios->modelKeys(),
                ])
                ->log('Trip invoice issued');

            return TripInvoiceResult::done($trip);
        });
    }
}
