<?php

namespace App\Actions\Folio;

use App\Actions\Events\ReopenEvent;
use App\Enums\ArInvoiceStatus;
use App\Enums\FolioStatus;
use App\Models\ArInvoice;
use App\Models\Folio;
use App\Models\User;
use App\Services\EInvoice\FolioEInvoiceLock;
use App\Services\Folio\FolioOwner;
use App\Services\Packages\TripInvoicing;
use Illuminate\Support\Facades\DB;

class ReopenFolio
{
    public function __construct(private FolioEInvoiceLock $eInvoiceLock, private TripInvoicing $tripInvoicing) {}

    /**
     * Reopen a Closed folio. A Voided folio cannot reopen, and neither can one with an AR invoice that is not Void (`folio_has_ar_invoice`) or on an e-invoice LHDN holds (`folio_has_e_invoice`, see `FolioEInvoiceLock`), or one an issued trip invoice covers (`trip_invoice_issued`). The invoice number stays on the folio, so closing it again
     * issues no new number. Reopening an event folio puts its Completed event back to Confirmed. The folio row is locked first and a refusal writes and logs nothing. Permissions are
     * checked by the route. See docs/13-folio/01-folios-and-lines.md.
     */
    public function __invoke(User $actor, Folio $folio): FolioStatusResult
    {
        return DB::transaction(function () use ($actor, $folio): FolioStatusResult {
            $current = Folio::query()->lockForUpdate()->findOrFail($folio->id);

            if (! $current->status->canTransitionTo(FolioStatus::Open)) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_NOT_CLOSED);
            }

            if (ArInvoice::query()->where('folio_id', $current->id)->where('status', '<>', ArInvoiceStatus::Void)->exists()) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_HAS_AR_INVOICE);
            }

            if ($this->eInvoiceLock->for($current) !== null) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_HAS_E_INVOICE);
            }

            if ($this->tripInvoicing->invoicedTripOf($current) !== null) {
                return FolioStatusResult::refused(FolioStatusResult::REFUSAL_TRIP_INVOICE_ISSUED);
            }

            $current->forceFill([
                'status' => FolioStatus::Open,
                'closed_at' => null,
                'closed_by' => null,
            ])->save();

            app(ReopenEvent::class)($current);

            activity()
                ->performedOn(app(FolioOwner::class)->of($current))
                ->causedBy($actor)
                ->event('folio.reopened')
                ->withProperties([
                    'property_id' => $current->property_id,
                    'folio_id' => $current->id,
                ])
                ->log('Folio reopened');

            return FolioStatusResult::done($current);
        });
    }
}
