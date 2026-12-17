<?php

namespace App\Actions\Packages;

use App\Actions\Payments\RecordPayment;
use App\Data\Packages\PayTripData;
use App\Data\Payments\NewPaymentData;
use App\Enums\FolioStatus;
use App\Enums\FolioType;
use App\Enums\PaymentPurpose;
use App\Enums\PermissionEnum;
use App\Enums\ReservationStatus;
use App\Models\Folio;
use App\Models\PackageStay;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Trip;
use App\Models\User;
use App\Services\Packages\TripLodges;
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
    ) {}

    /**
     * Take one payment for a whole trip and record it at each lodge, in one transaction. Each live stay's balance due
     * comes from its own `BookingSummary`. An amount of the whole trip balance or more pays every balance in full, and
     * anything above it goes to the lead stay. A part payment is shared in proportion to the balances, in cents, and
     * the cents left by rounding go to the lead (or, when the lead owes nothing, to the largest balance). Each share is
     * an Advance (`RecordPayment`) on the stay's Master folio, or on its first live unit when it has none, with the same
     * method at that lodge: the active method of the same type and name, else the only active one of that type. The
     * payment key of each share is derived from the form's key, so a repeat records nothing twice.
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

        $trip = Trip::query()->find($own->package_group_id);
        $stays = [];

        foreach (PackageStay::query()->where('package_group_id', $own->package_group_id)->with(['property', 'reservation'])->orderBy('leg_order')->get() as $link) {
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
                'isLead' => $stay->id === ($trip->lead_reservation_id ?? $own->selling_reservation_id),
            ];
        }

        $shares = $this->shares(BigDecimal::of($data->amount)->toScale(2, RoundingMode::Down), $stays);

        try {
            $payments = DB::transaction(function () use ($actor, $stays, $shares, $data, $trip, $own): array {
                $payments = [];
                $logged = [];

                foreach ($stays as $index => $stay) {
                    if ($shares[$index]->isZero()) {
                        continue;
                    }

                    $payment = $this->record($actor, $stay['reservation'], $stay['method'], (string) $shares[$index], $data);
                    $payments[] = $payment;
                    $logged[] = ['reservation_id' => $stay['reservation']->id, 'payment_id' => $payment->id, 'amount' => (string) $shares[$index]];
                }

                $lead = Reservation::query()->find($trip->lead_reservation_id ?? $own->selling_reservation_id);

                activity()
                    ->performedOn($lead)
                    ->causedBy($actor)
                    ->event('trip.paid')
                    ->withProperties([
                        'amount' => (string) BigDecimal::of($data->amount)->toScale(2),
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
     * Each stay's share of the amount, in the order of `$stays`.
     *
     * @param  list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal, isLead: bool}>  $stays
     * @return list<BigDecimal>
     */
    private function shares(BigDecimal $amount, array $stays): array
    {
        $owed = BigDecimal::sum(BigDecimal::zero(), ...array_column($stays, 'balance'));
        $leadIndex = $this->leadIndex($stays);

        if ($owed->isZero() || $amount->isGreaterThanOrEqualTo($owed)) {
            $shares = array_column($stays, 'balance');
            $shares[$leadIndex] = $shares[$leadIndex]->plus($amount->minus($owed));

            return array_values(array_map(fn (BigDecimal $share): BigDecimal => $share->toScale(2), $shares));
        }

        $shares = array_map(fn (array $stay): BigDecimal => $amount->multipliedBy($stay['balance'])->dividedBy($owed, 2, RoundingMode::Down), $stays);
        $takesCents = $leadIndex;

        if (! $stays[$leadIndex]['balance']->isPositive()) {
            foreach ($stays as $index => $stay) {
                if ($stay['balance']->isGreaterThan($stays[$takesCents]['balance'])) {
                    $takesCents = $index;
                }
            }
        }

        $shares[$takesCents] = $shares[$takesCents]->plus($amount->minus(BigDecimal::sum(BigDecimal::zero(), ...$shares)));

        return array_values($shares);
    }

    /**
     * @param  list<array{reservation: Reservation, lodge: Property, method: PaymentMethod, balance: BigDecimal, isLead: bool}>  $stays
     */
    private function leadIndex(array $stays): int
    {
        foreach ($stays as $index => $stay) {
            if ($stay['isLead']) {
                return $index;
            }
        }

        return 0;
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
     * @throws TripPaymentRefused
     */
    private function record(User $actor, Reservation $stay, PaymentMethod $method, string $amount, PayTripData $data): Payment
    {
        $master = Folio::query()->where('reservation_id', $stay->id)->where('type', FolioType::Master)->where('status', FolioStatus::Open)->orderBy('id')->first();
        $unit = $master === null ? $stay->units()->whereIn('status', ['confirmed', 'checked_in'])->orderBy('id')->first() : null;

        if ($master === null && $unit === null) {
            throw new TripPaymentRefused('folio_not_open', $stay->property->name);
        }

        $result = ($this->recordPayment)($actor, $stay, $master, $unit, new NewPaymentData(
            paymentMethodId: $method->id,
            purpose: PaymentPurpose::Advance,
            amount: $amount,
            reference: $data->reference,
            idempotencyKey: Uuid::uuid5($data->idempotencyKey, 'trip-stay:'.$stay->id)->toString(),
            notes: $data->notes,
        ));

        if ($result->isRefused() || $result->payment === null) {
            throw new TripPaymentRefused((string) ($result->refusal ?? 'payment_failed'), $stay->property->name);
        }

        return $result->payment;
    }
}
