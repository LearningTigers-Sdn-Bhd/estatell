<?php

namespace App\Actions\Packages;

use App\Actions\Payments\PaymentResult;
use App\Actions\Payments\RecordPayment;
use App\Data\Packages\PayTripData;
use App\Data\Payments\NewPaymentData;
use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\PaymentPurpose;
use App\Models\Event;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;
use App\Services\NightAudit\CurrentBusinessDate;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripPaymentPlanner;
use App\Services\Packages\TripPostingKeys;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

class PayTrip
{
    public function __construct(
        private RecordPayment $recordPayment,
        private TripPaymentPlanner $tripPaymentPlanner,
        private TripPostingKeys $tripPostingKeys,
        private CurrentBusinessDate $currentBusinessDate,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    /**
     * Take one payment for a whole trip and record it at each lodge, in one transaction. `TripPaymentPlanner` shares the
     * amount by what each booking owes, with the lead stay as the main part. Each share is an Advance (`RecordPayment`) on the stay's Master folio, or on its first live unit when
     * it has none, or on a day trip's event folio, with the same method at that lodge: the active method of the same type and name, else the only active
     * one of that type. Every share carries the trip and one receipt number from the trip lodge. A Fixed surcharge is
     * charged once: on the lead's share, or on the largest one when the lead takes none; a Percent one follows each share.
     *
     * The payment key of each share is derived from the form's key, so a repeat records nothing twice and returns the
     * first payments, even when the balances changed in between. The folios are locked before the receipt number is
     * taken, in the order `RecordPayment` uses, so the two never wait on each other.
     *
     * `received_on` is the day given, at every lodge that has reached it. A day after this lodge's business date is refused.
     *
     * Refuses, writing nothing: a reservation in no trip (`not_in_trip`); a lodge where the actor has no
     * `payment.record` (`trip_payment_access_denied`); a lodge with no matching method (`trip_method_missing`); and any
     * refusal of `RecordPayment` at any lodge. Logs `trip.paid` on the lead with each share.
     * See docs/09-packages/04-cross-property-packages.md#pay-the-trip.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation, PayTripData $data): PayTripResult
    {
        $own = $reservation->packageStay;

        if ($own === null) {
            return PayTripResult::refused(PayTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $method = PaymentMethod::query()->where('property_id', $property->id)->find($data->paymentMethodId);

        if ($method === null) {
            return PayTripResult::refused(PayTripResult::REFUSAL_METHOD_MISSING, $property->name);
        }

        $trip = Trip::query()->with('property')->find($own->package_group_id);

        if ($trip === null) {
            return PayTripResult::refused(PayTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $keys = $this->tripPostingKeys->payments($data->idempotencyKey, $reservation);
        $recorded = $this->recorded($keys);

        if ($recorded !== []) {
            return PayTripResult::paid($recorded);
        }

        $receivedOn = $data->receivedOn;

        if ($receivedOn !== null && $receivedOn > ($this->currentBusinessDate->date($property)?->toDateString() ?? $receivedOn)) {
            return PayTripResult::refused(PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE, $property->name);
        }

        $plan = $this->tripPaymentPlanner->plan($actor, $property, $reservation, $trip, $method, $data->amount);

        if ($plan->refusal !== null) {
            return PayTripResult::refused($plan->refusal, $plan->lodgeName);
        }

        try {
            $payments = DB::transaction(function () use ($actor, $plan, $data, $trip, $keys): array {
                $targets = [];

                foreach (array_keys($plan->taking()) as $index) {
                    $targets[$index] = $this->lockTarget($plan->stays[$index]['booking']);
                }

                $recorded = $this->recorded($keys);

                if ($recorded !== []) {
                    return $recorded;
                }

                $receiptNumber = ($this->nextDocumentNumber)($trip->property, DocumentType::Receipt)->reference;
                $payments = [];
                $logged = [];

                foreach ($plan->taking() as $index => $share) {
                    $stay = $plan->stays[$index];
                    $payment = $this->record($actor, $stay['booking'], $targets[$index], new NewPaymentData(
                        paymentMethodId: $stay['method']->id,
                        purpose: PaymentPurpose::Advance,
                        amount: (string) $share,
                        reference: $data->reference,
                        idempotencyKey: $this->tripPostingKeys->share($data->idempotencyKey, $stay['booking']),
                        receivedOn: $this->receivedOnAt($stay['lodge'], $data->receivedOn),
                        notes: $data->notes,
                        tripId: $trip->id,
                        receiptNumber: $receiptNumber,
                        chargeFixedFee: $index === $plan->feeIndex,
                    ));
                    $payments[] = $payment;
                    $logged[] = [$stay['booking'] instanceof Event ? 'event_id' : 'reservation_id' => $stay['booking']->id, 'payment_id' => $payment->id, 'amount' => (string) $share];
                }

                activity()
                    ->performedOn($trip->leadReservation)
                    ->causedBy($actor)
                    ->event('trip.paid')
                    ->withProperties([
                        'amount' => (string) BigDecimal::of($data->amount)->toScale(2),
                        'receipt_number' => $receiptNumber,
                        'shares' => $logged,
                    ])
                    ->log('Trip paid');

                return $payments;
            });
        } catch (TripPaymentRefused $refused) {
            return PayTripResult::refused($refused->refusal, $refused->lodgeName);
        }

        return PayTripResult::paid($payments);
    }

    /**
     * The day the money came in, for one lodge. A lodge whose night audit is behind has not reached that day yet, so its
     * share takes its own business date (null) in place of a refusal.
     */
    private function receivedOnAt(Property $lodge, ?string $receivedOn): ?string
    {
        $businessDate = $this->currentBusinessDate->date($lodge)?->toDateString();

        return $receivedOn !== null && $businessDate !== null && $receivedOn > $businessDate ? null : $receivedOn;
    }

    /**
     * The payments an earlier request with the same form key recorded, in order: every share, or the one payment of a form
     * first sent for one stay.
     *
     * @param  list<string>  $keys  From `TripPostingKeys::payments()`
     * @return list<Payment>
     */
    private function recorded(array $keys): array
    {
        return array_values(Payment::query()
            ->whereIn('folio_line_id', FolioLine::query()->whereIn('idempotency_key', $keys)->select('id'))
            ->orderBy('id')
            ->get()
            ->all());
    }

    /**
     * Lock where the stay's share goes: its open Master folio, else its first live unit and the folio that unit has. A stay
     * with no live unit (checked out, or cancelled with a fee) takes it on its open unit folio that owes the most. A day
     * trip takes it on its event folio.
     *
     * @return array{0: Folio|null, 1: ReservationUnit|null}
     *
     * @throws TripPaymentRefused
     */
    private function lockTarget(Reservation|Event $stay): array
    {
        if ($stay instanceof Event) {
            $folio = Folio::query()->where('event_id', $stay->id)->where('status', FolioStatus::Open)->orderBy('id')->lockForUpdate()->first();

            return [$folio ?? throw new TripPaymentRefused('folio_not_open', $stay->property->name), null];
        }

        $master = Folio::query()->where('reservation_id', $stay->id)->where('type', FolioType::Master)->where('status', FolioStatus::Open)->orderBy('id')->lockForUpdate()->first();

        if ($master !== null) {
            return [$master, null];
        }

        $unit = ReservationUnit::query()->where('reservation_id', $stay->id)->whereIn('status', ['confirmed', 'checked_in'])->orderBy('id')->lockForUpdate()->first();

        if ($unit !== null) {
            Folio::query()->where('reservation_unit_id', $unit->id)->where('type', FolioType::Unit)->orderBy('id')->lockForUpdate()->first();

            return [null, $unit];
        }

        $owing = Folio::query()->where('reservation_id', $stay->id)->where('type', FolioType::Unit)->where('status', FolioStatus::Open)->orderBy('id')->lockForUpdate()->get()
            ->loadSum('lines', 'amount')
            ->sortByDesc(fn (Folio $folio): float => (float) $folio->getAttribute('lines_sum_amount'))
            ->first();

        return [$owing ?? throw new TripPaymentRefused('folio_not_open', $stay->property->name), null];
    }

    /**
     * @param  array{0: Folio|null, 1: ReservationUnit|null}  $target
     *
     * @throws TripPaymentRefused
     */
    private function record(User $actor, Reservation|Event $stay, array $target, NewPaymentData $payment): Payment
    {
        $result = $stay instanceof Event
            ? $this->recordPayment->forEvent($actor, $target[0] ?? throw new TripPaymentRefused('folio_not_open', $stay->property->name), $payment)
            : ($this->recordPayment)($actor, $stay, $target[0], $target[1], $payment);

        if ($result->isRefused() || $result->payment === null) {
            throw new TripPaymentRefused((string) ($result->refusal ?? 'payment_failed'), $stay->property->name);
        }

        return $result->payment;
    }
}
