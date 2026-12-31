<?php

namespace App\Data\Payments;

use App\Enums\PaymentPurpose;
use Spatie\LaravelData\Data;

/**
 * One payment to record. `amount` is the amount paid on the bill as a decimal string; any surcharge and its tax are
 * added on top. `idempotencyKey` is a UUID sent by the form: the payment line key is `payment:{uuid}`.
 * The manual folio page also gives `serviceDate` (a `Y-m-d` day in `ServiceDateRange`) and `manualBatchId`. An Old system
 * payment must give `serviceDate`, the day the old PMS took the money (any real day up to the business date).
 * `SaveOldFolios` also gives `migrated` (the line is copied from the old system) and `lineKey` (the key of the payment line, `migrated:{folio_id}:{uuid}`, in place of `payment:{idempotencyKey}`).
 * `allowOtaCollected` lets the method be an OTA collected one. The Record payment Dialog and the wastays replay set it; check-in and check-out collection do not.
 * `guestPaysTaxes` marks the Advance of Collect now for the taxes a guest pays while a company pays the room: it pays charges that stay on the unit folio, so `advance_on_master` does not apply.
 * `paysUnitFolioCharges` marks the Advance of Collect now for the charges that go to the unit's own folio (a speedboat fare) while the rooms go to the Master: `advance_on_master` does not apply either.
 * `issueReceipt` off gives the payment no receipt number: `PostOtaCollectedPayment` posts money the OTA took, not the desk.
 * `allowOnline` lets the method be the system Online one. Only `ConfirmBookingHold` sets it.
 * `receivedOn` is the day the money came in (`Y-m-d`), up to the business date. Without it the payment takes the
 * service date, or the business date. `notes` is a free remark for staff.
 * `tripId` and `receiptNumber` mark a share of one payment for a whole trip: `PayTrip` gives every share the trip lodge's number,
 * so no number is taken here. `chargeFixedFee` off leaves out a Fixed surcharge, because another share of the trip charges it.
 * See docs/14-payments/01-payments-and-refunds.md.
 */
class NewPaymentData extends Data
{
    public function __construct(
        public int $paymentMethodId,
        public PaymentPurpose $purpose,
        public string $amount,
        public ?string $reference,
        public string $idempotencyKey,
        public ?string $serviceDate = null,
        public ?int $manualBatchId = null,
        public bool $migrated = false,
        public ?string $lineKey = null,
        public bool $allowOtaCollected = false,
        public bool $issueReceipt = true,
        public bool $guestPaysTaxes = false,
        public bool $paysUnitFolioCharges = false,
        public bool $allowOnline = false,
        public ?string $receivedOn = null,
        public ?string $notes = null,
        public ?string $tripId = null,
        public ?string $receiptNumber = null,
        public bool $chargeFixedFee = true,
    ) {}
}
