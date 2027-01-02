<?php

namespace App\Data\Packages;

use App\Models\ArInvoice;
use App\Models\Trip;
use App\Services\Packages\TripSummaryDocument;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;

/**
 * The trip's money on the Trip card: the sums of every stay's booking summary at its lodge. Decimal strings; `balanceDue`
 * is the signed net (total less paid). `amountToPay` is what the bookings still owe, never below 0, which pays every one in full, and `credits` is the money on a booking that owes nothing: total less paid plus the credits is `amountToPay`. `invoiceNumber` is set while the trip invoice is issued; `openFolios` counts the trip's
 * folios still open, which must be 0 to issue it. `billsAgent` is true while the lead has an open folio paid by a company,
 * so the trip is settled to the City ledger instead; `arInvoiceId` is the agent's AR invoice once it is (not Void). See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
 */
class TripMoneyData extends Data
{
    /**
     * @param  list<TripCreditData>  $credits
     */
    public function __construct(
        public string $total,
        public string $paid,
        public string $balanceDue,
        public string $amountToPay,
        public ?string $invoiceNumber = null,
        public bool $invoiced = false,
        public int $openFolios = 0,
        public bool $billsAgent = false,
        public ?int $arInvoiceId = null,
        public ?string $arInvoiceNumber = null,
        public array $credits = [],
    ) {}

    public static function fromSummary(TripSummaryDocument $trip, ?Trip $invoicing = null, int $openFolios = 0, bool $billsAgent = false, ?ArInvoice $arInvoice = null): self
    {
        return new self(
            total: (string) $trip->total,
            paid: (string) BigDecimal::of((string) $trip->paid)->plus((string) $trip->billed)->toScale(2),
            balanceDue: (string) $trip->balanceDue,
            amountToPay: (string) $trip->amountToPay,
            invoiceNumber: $invoicing?->invoiced_at === null ? null : $invoicing->invoice_number,
            invoiced: $invoicing?->invoiced_at !== null,
            openFolios: $openFolios,
            billsAgent: $billsAgent,
            arInvoiceId: $arInvoice?->id,
            arInvoiceNumber: $arInvoice?->number,
            credits: array_map(TripCreditData::fromPart(...), $trip->credits()),
        );
    }
}
