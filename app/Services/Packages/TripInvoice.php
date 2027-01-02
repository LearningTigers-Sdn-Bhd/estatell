<?php

namespace App\Services\Packages;

use App\Models\Folio;
use App\Models\Trip;
use App\Services\Folio\DateRange;
use App\Services\Folio\DocumentPayment;
use App\Services\Folio\FolioInvoice;
use App\Services\Property\AmountInWords;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Works out the one invoice of an invoiced trip: every folio of the trip (`TripInvoicing::folios`) through
 * `FolioInvoice`, so each lodge's lines and taxes print as on its own folio invoice, under a heading per stay; every
 * payment (a whole trip payment as one row; Trip settlement pairs left out, they cancel out); one total and balance. Bill to and the switches come from the lead's folio and the trip lodge. It stores
 * nothing. See docs/09-packages/04-cross-property-packages.md#trip-invoice.
 */
class TripInvoice
{
    public function __construct(
        private TripInvoicing $tripInvoicing,
        private FolioInvoice $folioInvoice,
        private AmountInWords $amountInWords,
    ) {}

    public function for(Trip $trip): TripInvoiceDocument
    {
        $trip->loadMissing('property.settings', 'property.printSetting');
        $folios = $this->tripInvoicing->folios($trip)
            ->sortBy(fn (Folio $folio): array => [$folio->reservation_id === $trip->lead_reservation_id ? 0 : 1, $folio->event?->starts_on->toDateString() ?? $folio->reservation->units()->min('arrival_date'), $folio->id])
            ->values();
        $parts = [];
        $payments = [];
        $total = $paid = BigDecimal::zero();
        $arrivals = $departures = [];

        foreach ($folios as $folio) {
            $invoice = $this->folioInvoice->for($folio);
            [$from, $to] = $this->dates($folio);
            $arrivals[] = $from;
            $departures[] = $to;

            $parts[] = new TripInvoicePart(
                heading: $folio->property->name.' · '.($folio->event->number ?? $folio->reservation->reference).' · '.DateRange::long($from, $to),
                invoice: $invoice,
            );
            $payments = [...$payments, ...array_filter($invoice->payments, fn (DocumentPayment $payment): bool => $payment->billing !== DocumentPayment::BILLING_TRIP_SETTLEMENT)];
            $total = $total->plus($invoice->total);
            $paid = $paid->plus($invoice->paid)->plus($invoice->billed);
        }

        usort($payments, fn ($a, $b): int => $a->date <=> $b->date);
        $payments = DocumentPayment::mergeTripShares($payments);
        $lead = $parts[0]->invoice ?? null;
        $stay = null;

        if ($arrivals !== []) {
            $arrival = min($arrivals);
            $departure = max($departures);
            $stay = DateRange::long($arrival, $departure).' · '.trans_choice(':count night|:count nights', (int) $arrival->diffInDays($departure));
        }

        $strip = array_values(array_map(
            fn (array $cell): array => $cell['label'] === __('Stay') && $stay !== null ? ['label' => __('Trip'), 'lines' => [$stay]] : $cell,
            $lead->strip ?? [],
        ));
        $settings = $trip->property->printSetting;
        $currency = $trip->property->settings->currency;

        return new TripInvoiceDocument(
            invoiceNumber: (string) $trip->invoice_number,
            issuedOn: ($trip->invoiced_at ?? CarbonImmutable::now())->setTimezone($trip->property->settings->time_zone),
            currency: $currency,
            strip: $strip,
            parts: $parts,
            payments: $payments,
            total: (string) $total->toScale(2),
            balance: (string) $total->minus($paid)->toScale(2),
            totalInWords: $settings->show_amount_in_words ? $this->amountInWords->for((string) $total->toScale(2), $currency) : null,
            showSignatureLines: $settings->show_signature_lines,
            taxNotes: array_values(array_unique(array_merge(...array_map(fn (TripInvoicePart $part): array => $part->invoice->taxNotes, $parts)))),
        );
    }

    /**
     * The first and last day of the folio's stay (its live units, or every unit when none is live), or of its day trip.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function dates(Folio $folio): array
    {
        if ($folio->event !== null) {
            return [CarbonImmutable::parse($folio->event->starts_on->toDateString()), CarbonImmutable::parse($folio->event->ends_on->toDateString())];
        }

        $units = $folio->reservation->units()->get(['arrival_date', 'departure_date', 'status']);
        $live = $units->filter(fn ($unit): bool => $unit->status->holdsInventory());
        $dated = $live->isEmpty() ? $units : $live;

        return [CarbonImmutable::parse($dated->min('arrival_date')), CarbonImmutable::parse($dated->max('departure_date'))];
    }
}
