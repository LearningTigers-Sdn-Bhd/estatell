<?php

namespace App\Data\Folio;

use App\Data\Packages\TripRefundData;
use App\Data\Shared\BadgeData;
use App\Enums\TransactionKind;
use Spatie\LaravelData\Data;

/**
 * One row of the folio page. `state` is old (a line copied from the old system), posted or scheduled. `level` is 0 for a charge or a payment and 1 or 2 for
 * its discount and tax children. `tags` are `FolioRowTag` markers (Scheduled, Overridden, Reversal, Reversed, Refund) with their label and tone. A Posted
 * row has its `lineId` and the `actions` the user may take on it now (reverse, move, remove_discount, remove_rounding, refund, void).
 * Scheduled rows have neither. A payment or refund row carries its `methodType` (the `PaymentMethodType` value), its `paymentId` and its reference as `note`; a payment
 * also carries `refundable`, the amount left to refund, and `hasReceipt` when the user may download its receipt (on
 * any folio status, so it is not a row action). A row has its `kind`, and `printable` says it can go on a voucher
 * (a Scheduled row, or a posted line that is not a payment, a reversal or a reversed line) for a user who holds
 * `folio.print-voucher`.
 * A live room line of a night carries `correct_price` with its `unitId` and `unitNightId` for a user with
 * `reservations.change-price`. A posted row's `date` is its service date; `postedDate` is its posting date, set only
 * when the line was posted after the day it happened. A payment row has `receivedOn` when the money came in on another day
 * than its posting date, and its staff `notes`.
 * A row with `onFolio` is not a line of this folio: it is the parent charge of the taxes under it, which sits on the
 * folio `onFolio` names (a collected tax the guest pays while a company pays the room, see `CollectedTaxRows`). Its
 * amount is 0.00, it has no actions and it is never printable; the page shows it muted with a link to that folio.
 * A collected tax that Move charges put back under its room line carries `undo_tax_move` and `taxMoveGroup`, the move it
 * came with, so the Undo move Dialog can count the taxes that go back together. A credit move line (and its reversal)
 * has `pairFolio`, the folio of the other line of its pair, and the move's note in `notes`. A room charge from a Native POS
 * order has its `posOrderId`, which opens the read-only receipt. A share of a whole trip
 * payment that can be refunded has `tripPayment`, every share of that payment.
 */
class FolioRowData extends Data
{
    /**
     * @param  list<BadgeData>  $tags
     * @param  list<string>  $actions
     */
    public function __construct(
        public string $key,
        public string $state,
        public string $date,
        public string $description,
        public int $level,
        public ?string $unit,
        public string $amount,
        public array $tags,
        public ?int $lineId = null,
        public array $actions = [],
        public ?string $note = null,
        public ?int $paymentId = null,
        public ?string $refundable = null,
        public bool $hasReceipt = false,
        public ?TransactionKind $kind = null,
        public bool $printable = false,
        public ?int $unitId = null,
        public ?int $unitNightId = null,
        public ?string $postedDate = null,
        public ?string $methodType = null,
        public ?string $receivedOn = null,
        public ?string $notes = null,
        public ?FolioOptionData $onFolio = null,
        public ?string $taxMoveGroup = null,
        public ?FolioOptionData $pairFolio = null,
        public ?int $posOrderId = null,
        public ?TripRefundData $tripPayment = null,
    ) {}
}
