<?php

namespace App\Actions\Packages;

use App\Actions\Payments\RecordPayment;
use App\Data\Packages\PayTripData;
use App\Data\Payments\NewPaymentData;
use App\Enums\DocumentType;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\PaymentPurpose;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Enums\SurchargeType;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\Trip;
use App\Models\User;
use App\Services\NightAudit\NextDocumentNumber;
use App\Services\Packages\TripLodges;
use App\Services\Packages\TripShareSplit;
use App\Services\Reservations\BookingSummary;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class PayTrip
{
    public function __construct(
        private RecordPayment $recordPayment,
        private BookingSummary $bookingSummary,
        private TripLodges $tripLodges,
        private TripShareSplit $tripShareSplit,
        private NextDocumentNumber $nextDocumentNumber,
    ) {}

    /**
     * Take one payment for a whole trip and record it at each lodge, in one transaction. Each live stay's balance due
     * comes from its own `BookingSummary`, and `TripShareSplit` shares the amount by those balances, with the lead stay as
     * the main part. Each share is an Advance (`RecordPayment`) on the stay's Master folio, or on its first live unit when
     * it has none, with the same method at that lodge: the active method of the same type and name, else the only active
     * one of that type. Every share carries the trip and one receipt number from the trip lodge. A Fixed surcharge is
     * charged once: on the lead's share, or on the largest one when the lead takes none; a Percent one follows each share.
     *
     * The payment key of each share is derived from the form's key, so a repeat records nothing twice and returns the
     * first payments, even when the balances changed in between. The folios are locked before the receipt number is
     * taken, in the order `RecordPayment` uses, so the two never wait on each other.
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

        $links = PackageStay::query()->where('package_group_id', $trip->id)->with(['property', 'reservation'])->orderBy('leg_order')->get();
        $keys = array_values($links->map(fn (PackageStay $link): string => 'payment:'.$this->shareKey($data, $link->reservation_id))->all());
        $recorded = $this->recorded($keys);

        if ($recorded !== []) {
            return PayTripResult::paid($recorded);
        }

        $stays = [];

        foreach ($links as $link) {
            $stay = $link->reservation_id === $reservation->id ? $reservation : $link->reservation;

            if ($stay->status === ReservationStatus::Cancelled) {
                continue;
            }

            $lodge = $link->property_id === $property->id ? $property : $link->property;

            if (! $this->tripLodges->allows($actor, $property, $lodge, PermissionEnum::PaymentRecord)) {
                return PayTripResult::refused(PayTripResult::REFUSAL_ACCESS_DENIED, $lodge->name);
            }

            $lodgeMethod = $this->methodAt($lodge, $method);

            if ($lodgeMethod === null) {
                return PayTripResult::refused(PayTripResult::REFUSAL_METHOD_MISSING, $lodge->name);
            }

            $stays[] = [
                'reservation' => $stay,
                'lodge' => $lodge,
                'method' => $lodgeMethod,
                'balance' => BigDecimal::max(BigDecimal::zero(), BigDecimal::of($this->bookingSummary->for($lodge, $stay)->balanceDue ?? '0')),
            ];
        }

        if ($stays === []) {
            return PayTripResult::refused(PayTripResult::REFUSAL_NOT_IN_TRIP);
        }

        $lead = $this->leadIndex($stays, $trip);
        $shares = $this->tripShareSplit->shares(BigDecimal::of($data->amount)->toScale(2, RoundingMode::Down), array_column($stays, 'balance'), $lead);
        $taking = array_filter($shares, fn (BigDecimal $share): bool => ! $share->isZero());
        $feeIndex = $this->feeIndex($stays, $taking, $lead);

        try {
            $payments = DB::transaction(function () use ($actor, $stays, $taking, $feeIndex, $data, $trip, $keys): array {
                $targets = [];

                foreach (array_keys($taking) as $index) {
                    $targets[$index] = $this->lockTarget($stays[$index]['reservation']);
                }

                $recorded = $this->recorded($keys);

                if ($recorded !== []) {
                    return $recorded;
                }

                $receiptNumber = ($this->nextDocumentNumber)($trip->property, DocumentType::Receipt)->reference;
                $payments = [];
                $logged = [];

                foreach ($taking as $index => $share) {
                    $stay = $stays[$index];
                    $payment = $this->record($actor, $stay['reservation'], $targets[$index], new NewPaymentData(
                        paymentMethodId: $stay['method']->id,
                        purpose: PaymentPurpose::Advance,
                        amount: (string) $share,
                        reference: $data->reference,
                        idempotencyKey: $this->shareKey($data, $stay['reservation']->id),
                        notes: $data->notes,
                        tripId: $trip->id,
                        receiptNumber: $receiptNumber,
                        chargeFixedFee: $index === $feeIndex,
                    ));
                    $payments[] = $payment;
                    $logged[] = ['reservation_id' => $stay['reservation']->id, 'payment_id' => $payment->id, 'amount' => (string) $share];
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

    private function shareKey(PayTripData $data, int $reservationId): string
    {
        return Uuid::uuid5($data->idempotencyKey, 'trip-stay:'.$reservationId)->toString();
    }

    /**
     * The payments an earlier request with the same form key recorded, in order.
     *
     * @param  list<string>  $keys  The payment line key of every stay of the trip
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
     * The lead stay, or the first live stay when the lead is cancelled.
     *
     * @param  non-empty-list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     */
    private function leadIndex(array $stays, Trip $trip): int
    {
        foreach ($stays as $index => $stay) {
            if ($stay['reservation']->id === $trip->lead_reservation_id) {
                return $index;
            }
        }

        return 0;
    }

    /**
     * The share that charges the Fixed surcharge: the lead's, or the largest one when the lead takes no share or its method
     * has no Fixed surcharge. Null when no lodge's method has one.
     *
     * @param  non-empty-list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal}>  $stays
     * @param  array<int, BigDecimal>  $taking  The shares above 0
     */
    private function feeIndex(array $stays, array $taking, int $lead): ?int
    {
        $fixed = array_filter($taking, fn (int $index): bool => $stays[$index]['method']->surcharge_type === SurchargeType::Fixed, ARRAY_FILTER_USE_KEY);

        return match (true) {
            $fixed === [] => null,
            isset($fixed[$lead]) => $lead,
            default => $this->tripShareSplit->largest($fixed),
        };
    }

    /**
     * The lodge's own method for the one picked here: itself at this lodge; elsewhere the active method of the same type
     * and name, else the only active one of that type.
     */
    private function methodAt(Property $lodge, PaymentMethod $picked): ?PaymentMethod
    {
        if ($lodge->id === $picked->property_id) {
            return $picked;
        }

        $sameType = PaymentMethod::query()->where('property_id', $lodge->id)->where('type', $picked->type)->where('active', true)->get();

        return $sameType->first(fn (PaymentMethod $method): bool => mb_strtolower(trim($method->name)) === mb_strtolower(trim($picked->name)))
            ?? ($sameType->count() === 1 ? $sameType->first() : null);
    }

    /**
     * Lock where the stay's share goes: its open Master folio, else its first live unit and the folio that unit has.
     *
     * @return array{0: Folio|null, 1: ReservationUnit|null}
     *
     * @throws TripPaymentRefused
     */
    private function lockTarget(Reservation $stay): array
    {
        $master = Folio::query()->where('reservation_id', $stay->id)->where('type', FolioType::Master)->where('status', FolioStatus::Open)->orderBy('id')->lockForUpdate()->first();

        if ($master !== null) {
            return [$master, null];
        }

        $unit = ReservationUnit::query()->where('reservation_id', $stay->id)->whereIn('status', ['confirmed', 'checked_in'])->orderBy('id')->lockForUpdate()->first();

        if ($unit === null) {
            throw new TripPaymentRefused('folio_not_open', $stay->property->name);
        }

        Folio::query()->where('reservation_unit_id', $unit->id)->where('type', FolioType::Unit)->orderBy('id')->lockForUpdate()->first();

        return [null, $unit];
    }

    /**
     * @param  array{0: Folio|null, 1: ReservationUnit|null}  $target
     *
     * @throws TripPaymentRefused
     */
    private function record(User $actor, Reservation $stay, array $target, NewPaymentData $payment): Payment
    {
        $result = ($this->recordPayment)($actor, $stay, $target[0], $target[1], $payment);

        if ($result->isRefused() || $result->payment === null) {
            throw new TripPaymentRefused((string) ($result->refusal ?? 'payment_failed'), $stay->property->name);
        }

        return $result->payment;
    }
}
