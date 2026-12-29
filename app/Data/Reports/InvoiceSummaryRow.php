<?php

namespace App\Data\Reports;

use App\Enums\InvoiceKind;
use App\Models\Folio;
use App\Models\Trip;
use App\Services\Reports\InvoiceAmounts;
use App\Services\Reports\InvoicePeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Spatie\LaravelData\Data;

/**
 * One row of the Invoice summary report: one issued invoice. The property names are the column keys of
 * `ReportKey::InvoiceSummary`. `key` is `folio:{id}` or `trip:{id}`. `date` is the issue date in the property time
 * zone (`Y-m-d`). Money is the invoice as it is now: `charges + tax = total` and `total - paid - cityLedger = balance`.
 */
class InvoiceSummaryRow extends Data implements ReportRow, SearchableReportRow
{
    public function __construct(
        public string $key,
        public string $invoice,
        public string $date,
        public string $kind,
        public string $folio,
        public string $reservation,
        public string $billTo,
        public ?string $staff,
        public string $charges,
        public string $tax,
        public string $total,
        public string $paid,
        public string $cityLedger,
        public string $balance,
    ) {}

    /**
     * @return list<string|null>
     */
    public function searchTexts(): array
    {
        return [$this->invoice, $this->folio, $this->reservation, $this->billTo];
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'invoice' => $this->invoice,
            'date' => CarbonImmutable::parse($this->date)->format('j M Y'),
            'kind' => $this->kind,
            'folio' => $this->folio,
            'reservation' => $this->reservation,
            'bill_to' => $this->billTo,
            'staff' => $this->staff ?? '',
            ...array_map(fn (string $amount): string => number_format((float) $amount, 2), $this->money()),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'invoice' => $this->invoice,
            'date' => $this->date,
            'kind' => $this->kind,
            'folio' => $this->folio,
            'reservation' => $this->reservation,
            'bill_to' => $this->billTo,
            'staff' => $this->staff ?? '',
            ...array_map(fn (string $amount): float => round((float) $amount, 2), $this->money()),
        ];
    }

    /**
     * The money columns by column key.
     *
     * @return array{charges: string, tax: string, total: string, paid: string, city_ledger: string, balance: string}
     */
    public function money(): array
    {
        return [
            'charges' => $this->charges,
            'tax' => $this->tax,
            'total' => $this->total,
            'paid' => $this->paid,
            'city_ledger' => $this->cityLedger,
            'balance' => $this->balance,
        ];
    }

    /**
     * A Closed folio with an invoice number. Its reservation and booker, event, payer guest, payer company and closer
     * must be loaded. An event folio shows the event number in the Reservation column.
     */
    public static function fromFolio(Folio $folio, InvoiceAmounts $amounts, InvoicePeriod $period): self
    {
        return self::make(
            key: "folio:{$folio->id}",
            invoice: (string) $folio->invoice_number,
            issuedAt: $folio->closed_at,
            kind: InvoiceKind::Folio,
            folio: $folio->number,
            reservation: $folio->reservation->reference ?? $folio->event->number ?? '',
            billTo: self::billTo($folio),
            staff: $folio->closer?->name,
            amounts: $amounts,
            period: $period,
        );
    }

    /**
     * An issued trip invoice and the folios it covers, in folio id order, each with its reservation, booker and payers
     * loaded. The trip's lead reservation, its booker and the invoicer must be loaded. Bill to comes from the first
     * folio of the lead reservation, as on the trip invoice, else the lead booker.
     *
     * @param  Collection<int, Folio>  $folios
     */
    public static function fromTrip(Trip $trip, Collection $folios, InvoiceAmounts $amounts, InvoicePeriod $period): self
    {
        $lead = $folios->first(fn (Folio $folio): bool => $folio->reservation_id === $trip->lead_reservation_id);

        return self::make(
            key: "trip:{$trip->id}",
            invoice: (string) $trip->invoice_number,
            issuedAt: $trip->invoiced_at,
            kind: InvoiceKind::Trip,
            folio: $folios->pluck('number')->implode(', '),
            reservation: $trip->leadReservation->reference,
            billTo: $lead === null ? $trip->leadReservation->booker->full_name : self::billTo($lead),
            staff: $trip->invoicer?->name,
            amounts: $amounts,
            period: $period,
        );
    }

    /**
     * The payer company, else the payer guest, else the booker of the reservation, as on the Folio ledger.
     */
    private static function billTo(Folio $folio): string
    {
        return $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? $folio->reservation?->booker->full_name ?? '';
    }

    private static function make(
        string $key,
        string $invoice,
        ?CarbonImmutable $issuedAt,
        InvoiceKind $kind,
        string $folio,
        string $reservation,
        string $billTo,
        ?string $staff,
        InvoiceAmounts $amounts,
        InvoicePeriod $period,
    ): self {
        return new self(
            key: $key,
            invoice: $invoice,
            date: $issuedAt === null ? '' : $period->date($issuedAt),
            kind: $kind->label(),
            folio: $folio,
            reservation: $reservation,
            billTo: $billTo,
            staff: $staff,
            charges: self::amount($amounts->charges),
            tax: self::amount($amounts->tax),
            total: self::amount($amounts->total()),
            paid: self::amount($amounts->paid),
            cityLedger: self::amount($amounts->cityLedger),
            balance: self::amount($amounts->balance),
        );
    }

    private static function amount(BigDecimal $amount): string
    {
        return (string) $amount->toScale(2, RoundingMode::HalfUp);
    }
}
