<?php

namespace App\Services\Reservations;

use App\Services\Folio\DocumentLineGroups;
use App\Services\Folio\DocumentPayment;
use App\Services\Folio\DocumentTotals;
use Brick\Money\Currency;
use Carbon\CarbonImmutable;

/**
 * Everything the booking summary PDF prints, worked out by `BookingSummary`, so the view only prints. Without prices
 * `lines`, `paid`, `billed`, `balanceDue`, `balanceInWords` and `paymentDetails` are null and `payments` and `bankAccounts` are empty.
 * `stamp` is CANCELLED, NO-SHOW or null. `balanceDue` is signed (below 0 is a credit) and null when nothing is charged and nothing is paid. `rooms` lists every unit, with its status at the end for a Cancelled or NoShow unit (an event lists its facility bookings). Amounts are decimal strings with two decimals.
 */
final readonly class BookingSummaryDocument
{
    /**
     * @param  list<array{label: string, value: string, lines: list<string>}>  $strip  The info strip cells that have a value; `lines`
     *                                                                                 print under the value (the Bill to address and tax numbers).
     * @param  list<BookingSummaryRoom>  $rooms  One row per unit.
     * @param  list<DocumentPayment>  $payments
     * @param  list<string>  $cancellationPolicy  The policy texts, one paragraph each; empty when the section is left out.
     */
    public function __construct(
        /** The property's chosen title, for example "Proforma invoice". */
        public string $title,
        public string $reference,
        public CarbonImmutable $asAt,
        public Currency $currency,
        public ?string $stamp,
        public bool $showPrices,
        public array $strip,
        public array $rooms,
        public ?DocumentLineGroups $lines,
        public array $payments,
        public ?string $paid,
        public ?string $billed,
        public ?string $balanceDue,
        public ?string $balanceInWords,
        public array $cancellationPolicy,
        public ?string $paymentDetails,
        /** @var list<string> The available bank accounts, from `BankAccountLines`; only on the print. */
        public array $bankAccounts = [],
        /** @var list<string> The waived taxes, from `TaxWaiverNotes`; only with prices on the print. */
        public array $taxNotes = [],
        /** The heading above `rooms`: "Rooms", or "Facilities" on an event's summary. */
        public string $roomsHeading = 'Rooms',
        /** @var list<string> The column headings of `rooms`: dates, name, detail, quantity. */
        public array $roomColumns = ['Date', 'Room', 'Guest', 'Pax'],
        /** The totals block, only on a print with tax columns and charges. */
        public ?DocumentTotals $totals = null,
    ) {}

    /** The same document with another Stay in the info strip: the dates of the whole trip on a trip print. */
    public function withStay(string $stay): self
    {
        $strip = array_map(fn (array $cell): array => $cell['label'] === __('Stay') ? [...$cell, 'value' => $stay] : $cell, $this->strip);

        return new self(...[...get_object_vars($this), 'strip' => $strip]);
    }

    public function hasCharges(): bool
    {
        return $this->lines !== null && ($this->lines->groups !== [] || $this->lines->taxes !== []);
    }

    public function total(): ?string
    {
        return $this->lines?->total;
    }
}
