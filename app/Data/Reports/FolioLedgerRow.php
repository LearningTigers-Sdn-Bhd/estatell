<?php

namespace App\Data\Reports;

use App\Models\FolioLine;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * One row of the Folio ledger report: one folio line of any kind. The property names are the column keys of
 * `ReportKey::FolioLedger`. `key` is the folio line id. `amount` is signed, as in the ledger.
 */
class FolioLedgerRow extends Data implements ReportRow, SearchableReportRow
{
    public function __construct(
        public int $key,
        public string $date,
        public string $serviceDate,
        public string $folio,
        public string $reservation,
        public string $guest,
        public string $code,
        public string $description,
        public string $kind,
        public ?string $staff,
        public string $amount,
    ) {}

    /**
     * @return list<string|null>
     */
    public function searchTexts(): array
    {
        return [$this->folio, $this->reservation, $this->guest];
    }

    /**
     * @return array<string, string>
     */
    public function cells(): array
    {
        return [
            'date' => CarbonImmutable::parse($this->date)->format('j M Y'),
            'service_date' => CarbonImmutable::parse($this->serviceDate)->format('j M Y'),
            'folio' => $this->folio,
            'reservation' => $this->reservation,
            'guest' => $this->guest,
            'code' => $this->code,
            'description' => $this->description,
            'kind' => $this->kind,
            'staff' => $this->staff ?? '',
            'amount' => number_format((float) $this->amount, 2),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    public function values(): array
    {
        return [
            'date' => $this->date,
            'service_date' => $this->serviceDate,
            'folio' => $this->folio,
            'reservation' => $this->reservation,
            'guest' => $this->guest,
            'code' => $this->code,
            'description' => $this->description,
            'kind' => $this->kind,
            'staff' => $this->staff ?? '',
            'amount' => round((float) $this->amount, 2),
        ];
    }

    /**
     * The folio, its reservation or event, its payer guest or company, the transaction code and the user must be
     * loaded. A folio with no payer shows the booker of the reservation. An event folio shows the event number in the
     * Reservation column.
     */
    public static function fromModel(FolioLine $line): self
    {
        $folio = $line->folio;

        return new self(
            key: $line->id,
            date: $line->posting_date->toDateString(),
            serviceDate: $line->service_date->toDateString(),
            folio: $folio->number,
            reservation: $folio->reservation->reference ?? $folio->event->number ?? '',
            guest: $folio->payerCompany->name ?? $folio->payerGuest->full_name ?? $folio->reservation?->booker->full_name ?? '',
            code: $line->transactionCode->code,
            description: $line->description,
            kind: $line->kind->label(),
            staff: $line->user?->name,
            amount: $line->amount,
        );
    }
}
