<?php

namespace App\Http\Controllers\Reservations;

use App\Actions\CityLedger\ArInvoiceResult;
use App\Actions\Packages\IssueTripInvoice;
use App\Actions\Packages\ReopenTripInvoice;
use App\Actions\Packages\SettleTripResult;
use App\Actions\Packages\SettleTripToCityLedger;
use App\Actions\Packages\TripInvoiceResult;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\Reservation;
use App\Services\CityLedger\ArInvoiceRefusals;
use App\Services\Folio\FolioRefusals;
use App\Services\Packages\TripInvoice;
use App\Services\Packages\TripInvoicing;
use App\Services\Property\PrintedPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;

/**
 * The one invoice of a trip, from the Trip card of any of its reservations: issue it, reopen it, print it, or bill
 * the whole trip to the agent on one AR invoice.
 * See docs/09-packages/04-cross-property-packages.md#trip-invoice.
 */
class TripInvoiceController extends Controller
{
    public function store(Request $request, Property $property, Reservation $reservation, IssueTripInvoice $issueTripInvoice): RedirectResponse
    {
        $result = $issueTripInvoice($request->user(), $property, $reservation);

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => $this->message($result)]
            : ['type' => 'success', 'message' => __('Trip invoice :number issued.', ['number' => $result->trip?->invoice_number])]);

        return back();
    }

    public function reopen(Request $request, Property $property, Reservation $reservation, ReopenTripInvoice $reopenTripInvoice): RedirectResponse
    {
        $result = $reopenTripInvoice($request->user(), $property, $reservation);

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => $this->message($result)]
            : ['type' => 'success', 'message' => __('Trip invoice :number reopened. Its folios can reopen now.', ['number' => $result->trip?->invoice_number])]);

        return back();
    }

    /**
     * Settle trip to City ledger, for an agent trip: one AR invoice for the whole trip from the trip lodge.
     */
    public function settle(Request $request, Property $property, Reservation $reservation, SettleTripToCityLedger $settleTrip, ArInvoiceRefusals $arRefusals, FolioRefusals $folioRefusals): RedirectResponse
    {
        $result = $settleTrip($request->user(), $property, $reservation);

        if (! $result->isRefused()) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Trip billed to the agent on invoice :number.', ['number' => $result->arInvoice?->number])]);

            return back();
        }

        $refusal = (string) $result->refusal;
        $message = match ($refusal) {
            SettleTripResult::REFUSAL_NOT_IN_TRIP => __('This booking is not part of a trip.'),
            SettleTripResult::REFUSAL_ALREADY_SETTLED => __('The trip is already billed to the agent.'),
            SettleTripResult::REFUSAL_INVOICE_ISSUED => __('The trip invoice is issued. Reopen it on the Trip card before you bill the trip to the agent.'),
            SettleTripResult::REFUSAL_NO_COMPANY_FOLIO => __('The lead booking has no open folio paid by a company. Set the company as the payer of its Master folio first.'),
            SettleTripResult::REFUSAL_ACCESS_DENIED => __('You cannot close folios or bill the city ledger at :lodge. Ask its owner for access.', ['lodge' => $result->lodgeName]),
            SettleTripResult::REFUSAL_FOLIOS_OPEN => __('These folios still have a balance. Settle them first: :folios.', ['folios' => implode(', ', $result->folios)]),
            SettleTripResult::REFUSAL_FOLIO_IN_CREDIT => __('This folio is in credit. Refund or move the credit first: :folios.', ['folios' => implode(', ', $result->folios)]),
            SettleTripResult::REFUSAL_NO_BUSINESS_DATE => __(':lodge has no open business date.', ['lodge' => $result->lodgeName]),
            SettleTripResult::REFUSAL_DAY_TRIP_UNCHARGED => $this->unchargedMessage($result->folios),
            SettleTripResult::REFUSAL_CODE_MISSING => __(':lodge has no Trip settlement transaction code.', ['lodge' => $result->lodgeName]),
            default => $result->folioName.': '.(in_array($refusal, [ArInvoiceResult::REFUSAL_DIRECT_BILL_NOT_ALLOWED, ArInvoiceResult::REFUSAL_NO_COMPANY_PAYER, ArInvoiceResult::REFUSAL_NOTHING_TO_SETTLE], true)
                ? $arRefusals->message($refusal, $result->rooms)
                : $folioRefusals->message($refusal, $result->rooms)),
        };

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    /**
     * The trip invoice as an A4 PDF shown inline, on the trip lodge's letterhead. A trip without an issued invoice is a
     * 404. It stores nothing.
     */
    public function show(Property $property, Reservation $reservation, TripInvoicing $tripInvoicing, TripInvoice $tripInvoice, PrintedPdf $printedPdf): Response
    {
        $trip = $tripInvoicing->tripOf($reservation);

        abort_if($trip?->invoiced_at === null, 404);

        return $printedPdf->make($trip->property()->firstOrFail(), 'pdf.trip-invoice', ['invoice' => $tripInvoice->for($trip)])
            ->stream('invoice-'.$trip->invoice_number.'.pdf');
    }

    private function message(TripInvoiceResult $result): string
    {
        return match ($result->refusal) {
            TripInvoiceResult::REFUSAL_NOT_IN_TRIP => __('This booking is not part of a trip.'),
            TripInvoiceResult::REFUSAL_ALREADY_ISSUED => __('The trip invoice is already issued.'),
            TripInvoiceResult::REFUSAL_NOT_ISSUED => __('The trip invoice is not issued.'),
            TripInvoiceResult::REFUSAL_FOLIOS_OPEN => __('Close every folio of the trip first. Still open: :folios.', ['folios' => implode(', ', $result->folios)]),
            TripInvoiceResult::REFUSAL_NOTHING_TO_INVOICE => __('The trip has no folio to invoice.'),
            TripInvoiceResult::REFUSAL_HAS_AR_INVOICE => __('The trip is billed to the agent on a city ledger invoice. Issue a credit note instead of reopening it.'),
            TripInvoiceResult::REFUSAL_DAY_TRIP_UNCHARGED => $this->unchargedMessage($result->folios),
            TripInvoiceResult::REFUSAL_ACCESS_DENIED => __('The trip invoice belongs to :lodge. Ask its owner for access to its folios.', ['lodge' => $result->lodgeName]),
            default => __('The trip invoice could not be changed.'),
        };
    }

    /**
     * @param  list<string>  $dayTrips
     */
    private function unchargedMessage(array $dayTrips): string
    {
        return __('A day trip is not charged yet: :trips. Open it and use Post now, or wait for the night audit.', ['trips' => implode(', ', $dayTrips)]);
    }
}
