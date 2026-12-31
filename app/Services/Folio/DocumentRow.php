<?php

namespace App\Services\Folio;

use App\Enums\TransactionKind;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * One folio row as a customer document sees it: plain values, no model. The caller resolves the unit (see
 * LineSourceUnits) and builds the rows, and sets `nightly` from the line source, the same way for every document:
 * a unit night and its inclusions are nightly; a child line (discount, tax) takes its parent's flag; an add-on charged
 * PerNight or PerGuestNight is nightly; PerItem, PerStay and PerGuest add-ons, manual charges and policy fees (source
 * is the reservation unit) are not. Only nightly rows merge into "3 nights × 250.00". A Scheduled row has no line id. Amounts are decimal strings.
 */
final readonly class DocumentRow
{
    /**
     * @param  string|null  $unitLabel  The group heading of the unit, for example "Room 103 · Tan Wei Ming".
     * @param  string|null  $room  The unit's short room label for the Room column: the room number, or the room type
     *                             name when no room is assigned yet. Null for a line with no unit.
     * @param  int|null  $lineId  The folio line id, null for a Scheduled row.
     * @param  int|null  $reversalOfId  The line this row reverses.
     * @param  string|null  $unitSummary  The unit's row at the Summary detail level, without the nights: "Room 103 · Deluxe King",
     *                                    or "Deluxe King" when no room is assigned yet.
     * @param  string|null  $taxNumber  On a tax row, the registration number of its tax as the letterhead prints it ("SST W10-1808-32000123"). Null when the tax has none or the document prints none.
     * @param  DocumentRowSource|null  $source  What the taxes of a proforma match rows by; null on the documents without them.
     * @param  DocumentRowTax|null  $tax  On a tax row of a printed proforma, its property tax.
     * @param  array<int, string>  $applyingTaxes  On a charge row of such a proforma, the names of the taxes that apply to it, by tax id.
     * @param  int|null  $packageGuests  On a room night of a package sold per guest, the guests who are its quantity.
     * @param  DocumentLineTax|null  $lineTax  Set by `DocumentLineTaxes`.
     * @param  bool  $rounding  The folio's rounding, which prints above the total and never among the charges.
     */
    public function __construct(
        public TransactionKind $kind,
        public string $description,
        public CarbonImmutable $date,
        public int $quantity,
        public string $unitAmount,
        public string $amount,
        public ?int $unitId = null,
        public ?string $unitLabel = null,
        public ?int $lineId = null,
        public ?int $reversalOfId = null,
        public bool $nightly = false,
        public ?string $room = null,
        public ?string $taxNumber = null,
        public ?string $unitSummary = null,
        public ?DocumentRowSource $source = null,
        public ?DocumentRowTax $tax = null,
        public array $applyingTaxes = [],
        public ?int $packageGuests = null,
        public ?DocumentLineTax $lineTax = null,
        public bool $rounding = false,
    ) {}

    public function withDescription(string $description): self
    {
        return new self(...[...get_object_vars($this), 'description' => $description]);
    }

    /** A printed proforma has the quantity in its own column, so a Scheduled "Airport transfer ×2" drops its suffix. */
    public function withoutQuantitySuffix(): self
    {
        return $this->quantity > 1 ? $this->withDescription(Str::chopEnd($this->description, ' ×'.$this->quantity)) : $this;
    }

    /** This row with another part of the same price in it. The hotel's own part keeps its description. */
    public function withPart(self $part): self
    {
        return new self(...[
            ...get_object_vars($this),
            'description' => $this->source?->isPricePart() ? $this->description.', '.$part->description : $this->description,
            'unitAmount' => (string) BigDecimal::of($this->unitAmount)->plus($part->unitAmount)->toScale(2),
            'amount' => (string) BigDecimal::of($this->amount)->plus($part->amount)->toScale(2),
        ]);
    }

    public function withParent(string $parentKey): self
    {
        return new self(...[...get_object_vars($this), 'source' => $this->source === null ? null : new DocumentRowSource(...[...get_object_vars($this->source), 'parentKey' => $parentKey])]);
    }

    public function withTax(DocumentRowTax $tax): self
    {
        return new self(...[...get_object_vars($this), 'tax' => $tax]);
    }

    /**
     * @param  array<int, string>  $applyingTaxes
     */
    public function withCharge(array $applyingTaxes, ?int $packageGuests): self
    {
        return new self(...[...get_object_vars($this), 'applyingTaxes' => $applyingTaxes, 'packageGuests' => $packageGuests]);
    }

    public function withLineTax(DocumentLineTax $lineTax): self
    {
        return new self(...[...get_object_vars($this), 'lineTax' => $lineTax]);
    }
}
