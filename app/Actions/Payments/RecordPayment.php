<?php

namespace App\Actions\Payments;

use App\Actions\Folio\CloseSettledUnitFolio;
use App\Actions\Folio\CreateFolio;
use App\Actions\Folio\PostFolioCharge;
use App\Actions\Kiosk\AnnounceWalkInBooking;
use App\Actions\Webhooks\TriggerWebhook;
use App\Data\Payments\NewPaymentData;
use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\PaymentMethodType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\TransactionKind;
use App\Enums\WebhookEvent;
use App\Models\Event;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Folio\FolioRouter;
use App\Services\Folio\ServiceDateRange;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripPostingKeys;
use App\Services\Payments\AvailablePaymentMethod;
use App\Services\Payments\PaymentQuote;
use App\Services\Payments\PaymentQuoteResult;
use App\Services\Staff\StaffProperties;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordPayment
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PaymentQuote $paymentQuote,
        private CreateFolio $createFolio,
        private PostFolioCharge $postFolioCharge,
        private NextDocumentNumber $nextDocumentNumber,
        private FolioRouter $folioRouter,
        private CloseSettledUnitFolio $closeSettledUnitFolio,
        private ServiceDateRange $serviceDateRange,
        private AvailablePaymentMethod $availablePaymentMethod,
        private StaffProperties $staffProperties,
        private TripPostingKeys $tripPostingKeys,
    ) {}

    /**
     * Record a payment on a folio, or on a unit. Give exactly one. A unit with no folio yet gets its Unit folio here
     * (a deposit before check-in), and a unit that has one posts to it. The unit row (when given) and the folio row are
     * locked first, and every check runs before the first write, so a refusal writes and logs nothing. A SecurityDeposit
     * on a Master or ThirdParty folio is refused (`deposit_on_unit_only`), and so is an Advance on a unit whose Room
     * charges go to the Master folio (`advance_on_master`), unless it pays the guest's taxes or the unit folio's own charges. The last step closes the folio when it is an Open Unit folio of a
     * CheckedOut unit at 0 (`CloseSettledUnitFolio`). An Old system payment (`folio.manual` and an open migration window) takes no receipt number and no surcharge, needs a
     * reference and a service date of any real day up to the business date, and prints as "Paid in old system · {reference}". A payment with
     * `issueReceipt` off (an OTA collected payment a channel booking posts) takes no receipt number either. A share of a trip
     * payment (`tripId`) carries the `receiptNumber` that `PayTrip` took at the trip lodge. A surcharge
     * posts as a charge on the same folio, and the payment line covers the amount, the fee and its tax, so the balance
     * falls by the amount entered. The key `payment:{uuid}` (or the given `lineKey`) makes a repeat return the existing payment,
     * also when the same form already recorded a whole trip payment (`TripPostingKeys`). The route
     * checks the permission and that the folio or unit belongs to the reservation's property. `$actor` is null for a
     * payment no staff member took (the booking engine): `received_by` stays empty and an Old system method is refused.
     * `received_on` is the day given, else the service date (an Old system payment keeps the day the old PMS took it).
     * A day after the business date is refused (`received_on_in_future`). It never moves the posting date.
     * See docs/14-payments/01-payments-and-refunds.md.
     */
    public function __invoke(?User $actor, Reservation $reservation, ?Folio $folio, ?ReservationUnit $unit, NewPaymentData $data): PaymentResult
    {
        if (($folio === null) === ($unit === null)) {
            throw new InvalidArgumentException('Record a payment on a folio or on a unit, not both and not neither.');
        }

        return DB::transaction(function () use ($actor, $reservation, $folio, $unit, $data): PaymentResult {
            [$lockedUnit, $target] = $unit === null ? [null, $this->lockFolio($reservation, $folio)] : $this->lockUnit($reservation, $unit);
            $key = $data->lineKey ?? 'payment:'.$data->idempotencyKey;
            $existing = FolioLine::query()->whereIn('idempotency_key', $data->lineKey === null ? $this->tripPostingKeys->payments($data->idempotencyKey, $reservation) : [$key])->orderBy('id')->get();

            if ($existing->isNotEmpty()) {
                $payments = Payment::query()->with('folio')->whereIn('folio_line_id', $existing->pluck('id'))->orderBy('id')->get();
                $payment = $payments->first(fn (Payment $payment): bool => $payment->folio->reservation_id === $reservation->id)
                    ?? $payments->first(fn (Payment $payment): bool => $payment->trip_id !== null);

                return $payment === null
                    ? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
                    : PaymentResult::replayed($payment);
            }

            $property = $reservation->property;
            $businessDate = $this->currentBusinessDate->date($property);

            if ($businessDate === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($target !== null && $target->status !== FolioStatus::Open) {
                return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            if ($data->purpose === PaymentPurpose::SecurityDeposit && $target !== null && $target->type !== FolioType::Unit) {
                return PaymentResult::refused(PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY);
            }

            if ($target !== null && $target->type === FolioType::ThirdParty && $data->purpose !== PaymentPurpose::Settlement) {
                return PaymentResult::refused(PaymentResult::REFUSAL_PURPOSE_NOT_OFFERED);
            }

            if ($data->purpose === PaymentPurpose::Advance && ! $data->guestPaysTaxes && ! $data->paysUnitFolioCharges && $this->roomsGoToMaster($reservation, $lockedUnit, $target)) {
                return PaymentResult::refused(PaymentResult::REFUSAL_ADVANCE_ON_MASTER);
            }

            $method = $this->availablePaymentMethod->find($reservation, $data->paymentMethodId, $actor, $data->allowOtaCollected, $data->allowOnline);

            if ($method === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }

            $quote = $this->paymentQuote->quote($reservation, $method, $data->amount, $data->chargeFixedFee);

            if ($quote->refusal === PaymentResult::REFUSAL_AMOUNT_INVALID) {
                return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
            }

            $reference = filled($data->reference) ? trim((string) $data->reference) : null;

            $isOldSystem = $method->type === PaymentMethodType::OldSystem;

            if (($method->requires_reference || $isOldSystem) && $reference === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_REFERENCE_REQUIRED);
            }

            if ($quote->isRefused()) {
                return PaymentResult::refused((string) $quote->refusal);
            }

            $dateAllowed = $isOldSystem
                ? $data->serviceDate !== null && $this->serviceDateRange->allowsOldSystemPayment($businessDate, $data->serviceDate)
                : $data->serviceDate === null || $this->serviceDateRange->allows($property, $reservation, $businessDate, $data->serviceDate);

            if (! $dateAllowed) {
                return PaymentResult::refused(PaymentResult::REFUSAL_SERVICE_DATE_INVALID);
            }

            $postingDate = $businessDate->toDateString();
            $serviceDate = $data->serviceDate ?? $postingDate;
            $receivedOn = $data->receivedOn ?? $serviceDate;

            if ($receivedOn > $postingDate) {
                return PaymentResult::refused(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE);
            }

            $target ??= ($this->createFolio)($reservation, $lockedUnit);
            [$payment, $lines] = $this->write($actor, $reservation, $property, $target, $method, $quote, $data, $key, $reference, $postingDate, $serviceDate, $receivedOn);

            ($this->closeSettledUnitFolio)($actor, $target);

            app(AnnounceWalkInBooking::class)($reservation->property_id, $reservation->id);
            app(TriggerWebhook::class)(WebhookEvent::PaymentReceived, $payment->property_id, Payment::class, $payment->id);

            return PaymentResult::recorded($payment, $lines);
        });
    }

    /**
     * Record a payment on an event folio. An event folio has no units and no routing, so the money lands on this
     * folio. The same checks as a reservation folio run first, so a refusal writes and logs nothing: an Open Event
     * folio of the actor's property, Advance or Settlement only (`purpose_not_offered`), an active method of the
     * property that is not City ledger, OTA collected, Online or Old system (`method_not_available`), a reference
     * when the method needs one, and no service date (an event folio has no manual entry). The surcharge tax follows
     * the payer guest's nationality. The key `payment:{uuid}` makes a repeat return the existing payment. A day trip's share of a trip
     * payment carries the trip and its receipt number, as a stay's share does. Logs `payment.recorded` on the event. See docs/33-facilities/03-events-and-event-folios.md.
     */
    public function forEvent(User $actor, Folio $folio, NewPaymentData $data): PaymentResult
    {
        return DB::transaction(function () use ($actor, $folio, $data): PaymentResult {
            $target = Folio::query()->lockForUpdate()->findOrFail($folio->id);
            $key = $data->lineKey ?? 'payment:'.$data->idempotencyKey;
            $existing = FolioLine::query()->where('idempotency_key', $key)->first();

            if ($existing !== null) {
                $payment = Payment::query()->where('folio_line_id', $existing->id)->first();

                return $payment === null || $payment->folio_id !== $target->id
                    ? PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND)
                    : PaymentResult::replayed($payment);
            }

            if ($target->type !== FolioType::Event || ! $this->staffProperties->mayWorkAt($actor, $target->property_id)) {
                return PaymentResult::refused(PaymentResult::REFUSAL_PAYMENT_NOT_FOUND);
            }

            $property = $target->property;
            $businessDate = $this->currentBusinessDate->date($property);

            if ($businessDate === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($target->status !== FolioStatus::Open) {
                return PaymentResult::refused(PaymentResult::REFUSAL_FOLIO_NOT_OPEN);
            }

            if ($data->purpose === PaymentPurpose::SecurityDeposit) {
                return PaymentResult::refused(PaymentResult::REFUSAL_PURPOSE_NOT_OFFERED);
            }

            $method = $this->availablePaymentMethod->findFor($property, $data->paymentMethodId, $actor);

            if ($method === null || $method->type === PaymentMethodType::OldSystem) {
                return PaymentResult::refused(PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE);
            }

            $event = $target->event()->with('payerGuest')->firstOrFail();
            $quote = $this->paymentQuote->quoteFor($property, $event->payerGuest?->nationality_code, $method, $data->amount, $data->chargeFixedFee);

            if ($quote->refusal === PaymentResult::REFUSAL_AMOUNT_INVALID) {
                return PaymentResult::refused(PaymentResult::REFUSAL_AMOUNT_INVALID);
            }

            $reference = filled($data->reference) ? trim((string) $data->reference) : null;

            if ($method->requires_reference && $reference === null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_REFERENCE_REQUIRED);
            }

            if ($quote->isRefused()) {
                return PaymentResult::refused((string) $quote->refusal);
            }

            if ($data->serviceDate !== null) {
                return PaymentResult::refused(PaymentResult::REFUSAL_SERVICE_DATE_INVALID);
            }

            $postingDate = $businessDate->toDateString();
            $receivedOn = $data->receivedOn ?? $postingDate;

            if ($receivedOn > $postingDate) {
                return PaymentResult::refused(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE);
            }

            [$payment, $lines] = $this->write($actor, $event, $property, $target, $method, $quote, $data, $key, $reference, $postingDate, $postingDate, $receivedOn);

            app(TriggerWebhook::class)(WebhookEvent::PaymentReceived, $payment->property_id, Payment::class, $payment->id);

            return PaymentResult::recorded($payment, $lines);
        });
    }

    /**
     * Write the payment: its receipt number, the surcharge lines, the payment line and the payment row, and log
     * `payment.recorded` on the folio's owner. Every check has already passed.
     *
     * @return array{0: Payment, 1: list<FolioLine>}
     */
    private function write(?User $actor, Reservation|Event $owner, Property $property, Folio $target, PaymentMethod $method, PaymentQuoteResult $quote, NewPaymentData $data, string $key, ?string $reference, string $postingDate, string $serviceDate, string $receivedOn): array
    {
        $isOldSystem = $method->type === PaymentMethodType::OldSystem;
        $notes = filled($data->notes) ? trim((string) $data->notes) : null;
        $receiptNumber = $isOldSystem || ! $data->issueReceipt ? null : ($data->receiptNumber ?? ($this->nextDocumentNumber)($property, DocumentType::Receipt)->reference);
        $surchargeLines = [];

        if ($quote->tax !== null && $quote->surcharge !== null) {
            $item = $method->surchargeChargeItem;
            $surchargeLines = ($this->postFolioCharge)($actor, $target, $item->transactionCode, $item->name, 1, $quote->surcharge, $quote->tax, $key.':surcharge', $postingDate, serviceDate: $serviceDate);
        }

        $total = (string) $quote->total?->getAmount();
        $line = new FolioLine([
            'transaction_code_id' => $method->transaction_code_id,
            'kind' => TransactionKind::Payment,
            'description' => $isOldSystem ? __('Paid in old system · :reference', ['reference' => $reference]) : $method->name,
            'quantity' => 1,
            'unit_amount' => '-'.$total,
            'amount' => '-'.$total,
        ]);
        $line->folio_id = $target->id;
        $line->posting_date = $postingDate;
        $line->service_date = $serviceDate;
        $line->manual_batch_id = $data->manualBatchId;
        $line->migrated = $data->migrated;
        $line->idempotency_key = $key;
        $line->user_id = $actor?->id;
        $line->save();

        $payment = new Payment([
            'folio_id' => $target->id,
            'payment_method_id' => $method->id,
            'amount' => $total,
            'purpose' => $data->purpose,
            'status' => PaymentStatus::Completed,
            'reference' => $reference,
            'received_on' => $receivedOn,
            'notes' => $notes,
            'receipt_number' => $receiptNumber,
            'trip_id' => $data->tripId,
            'folio_line_id' => $line->id,
            'surcharge_line_id' => $surchargeLines[0]->id ?? null,
            'received_by' => $actor?->id,
            'received_at' => now(),
        ]);
        $payment->property_id = $property->id;
        $payment->save();

        activity()
            ->performedOn($owner)
            ->causedBy($actor)
            ->event('payment.recorded')
            ->withProperties([
                'property_id' => $property->id,
                'folio_id' => $target->id,
                'payment_id' => $payment->id,
                'payment_method_id' => $method->id,
                'purpose' => $data->purpose->value,
                'amount' => (string) $quote->amount?->getAmount(),
                'surcharge' => (string) $quote->surcharge?->getAmount(),
                'total' => $total,
                'receipt_number' => $receiptNumber,
                'posting_date' => $postingDate,
                'service_date' => $serviceDate,
                'received_on' => $receivedOn,
                'manual_batch_id' => $data->manualBatchId,
            ])
            ->log('Payment recorded');

        return [$payment->refresh(), [...$surchargeLines, $line->refresh()]];
    }

    /**
     * Whether an Advance would land on a Unit folio (or a unit entry) whose Room charges go to the Master folio.
     */
    private function roomsGoToMaster(Reservation $reservation, ?ReservationUnit $lockedUnit, ?Folio $target): bool
    {
        if ($target !== null && $target->type !== FolioType::Unit) {
            return false;
        }

        $unit = $lockedUnit ?? ReservationUnit::query()->where('reservation_id', $reservation->id)->find($target?->reservation_unit_id);

        return $unit !== null && $this->folioRouter->roomChargesGoToMaster($unit);
    }

    private function lockFolio(Reservation $reservation, ?Folio $folio): Folio
    {
        $locked = Folio::query()->lockForUpdate()->findOrFail($folio?->id);

        if ($locked->reservation_id !== $reservation->id) {
            throw new InvalidArgumentException('The folio belongs to another reservation.');
        }

        return $locked;
    }

    /**
     * Lock the unit row, then its own folio when it has one.
     *
     * @return array{0: ReservationUnit, 1: Folio|null}
     */
    private function lockUnit(Reservation $reservation, ReservationUnit $unit): array
    {
        $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);

        if ($locked->reservation_id !== $reservation->id) {
            throw new InvalidArgumentException('The unit belongs to another reservation.');
        }

        $folio = Folio::query()
            ->where('property_id', $locked->property_id)
            ->where('reservation_unit_id', $locked->id)
            ->where('type', FolioType::Unit)
            ->oldest('id')
            ->lockForUpdate()
            ->first();

        return [$locked, $folio];
    }
}
