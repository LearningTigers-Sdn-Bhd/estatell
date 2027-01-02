<?php

namespace App\Actions\Packages;

use App\Actions\Facilities\PostFacilityBooking;
use App\Actions\Folio\CorrectNightCharges;
use App\Actions\Folio\ReverseLine;
use App\Actions\Webhooks\TriggerWebhook;
use App\Enums\SystemTransactionCode;
use App\Enums\WebhookEvent;
use App\Models\FacilityBooking;
use App\Models\Folio;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationUnit;
use App\Models\User;
use App\Services\Packages\PlannedPartsUpdate;
use App\Services\Packages\PricePartsUpdatePlan;
use App\Services\Rates\Pricing\NightPricePart;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class UpdatePriceParts
{
    public function __construct(
        private PricePartsUpdatePlan $updatePlan,
        private SaveNightPriceParts $saveNightPriceParts,
        private CorrectNightCharges $correctNightCharges,
        private ReverseLine $reverseLine,
        private PostFacilityBooking $postFacilityBooking,
    ) {}

    /**
     * Give the package rooms and tours of a reservation the price parts of the Pricing tab now. A night or tour not
     * charged yet keeps the new parts for its charge; a charged one on an open folio is reversed and posted again on the
     * business date. The price before tax stays. A room or tour that cannot change (its folio is closed, the package has
     * no price for its party) is left as it is, and the Dialog says why. `$expectedDifference` is what the user saw: when
     * the difference is not that any more, nothing is written. The units and folios are locked first. The route checks
     * `reservations.change-price`. See docs/09-packages/06-price-parts.md#update-price-parts.
     */
    public function __invoke(User $actor, Property $property, Reservation $reservation, string $reason, string $expectedDifference): PricePartsUpdateResult
    {
        if (trim($reason) === '') {
            return PricePartsUpdateResult::refused(PricePartsUpdateResult::REFUSAL_REASON);
        }

        return DB::transaction(function () use ($actor, $property, $reservation, $reason, $expectedDifference): PricePartsUpdateResult {
            ReservationUnit::query()->where('reservation_id', $reservation->id)->orderBy('id')->lockForUpdate()->get();
            FacilityBooking::query()->where('reservation_id', $reservation->id)->orderBy('id')->lockForUpdate()->get();
            Folio::query()->where('reservation_id', $reservation->id)->orderBy('id')->lockForUpdate()->get();

            $updates = array_values(array_filter($this->updatePlan->for($property, $reservation), fn (PlannedPartsUpdate $update): bool => $update->changes()));

            if ($updates === []) {
                return PricePartsUpdateResult::refused(PricePartsUpdateResult::REFUSAL_NOTHING);
            }

            $difference = PricePartsUpdatePlan::difference($updates);

            if (! $difference->isEqualTo(Money::of($expectedDifference, $difference->getCurrency()))) {
                return PricePartsUpdateResult::refused(PricePartsUpdateResult::REFUSAL_CHANGED);
            }

            $discountCodeId = $property->transactionCodes()->where('system_key', SystemTransactionCode::Discount->value)->value('id');

            foreach ($updates as $update) {
                if ($update->unit !== null && $update->nightPlan !== null) {
                    foreach ($update->nightPlan->nights as $planned) {
                        ($this->saveNightPriceParts)($planned->night, $update->nightParts[$planned->night->id]);
                    }

                    ($this->correctNightCharges)($actor, $update->unit, $update->nightPlan, $discountCodeId);
                } elseif ($update->booking !== null) {
                    $this->tour($actor, $property, $update->booking, $update);
                }
            }

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.price_parts_updated')
                ->withProperties([
                    'property_id' => $property->id,
                    'updates' => array_map(fn (PlannedPartsUpdate $update): array => [
                        'reservation_unit_id' => $update->unit?->id,
                        'facility_booking_id' => $update->booking?->id,
                        'old_total' => (string) $update->oldTotal?->getAmount(),
                        'new_total' => (string) $update->newTotal?->getAmount(),
                        'charged' => $update->charged,
                        'parts' => $update->parts,
                    ], $updates),
                    'difference' => (string) $difference->getAmount(),
                    'reason' => trim($reason),
                ])
                ->log('Price parts updated');
            app(TriggerWebhook::class)(WebhookEvent::BookingUpdated, $property->id, Reservation::class, $reservation->id);

            return PricePartsUpdateResult::done(count($updates));
        });
    }

    private function tour(User $actor, Property $property, FacilityBooking $booking, PlannedPartsUpdate $update): void
    {
        $booking->priceParts()->delete();
        $booking->priceParts()->createMany(array_map(fn (NightPricePart $part): array => $part->toColumns(), $update->tourParts));
        $booking->unsetRelation('priceParts');

        if ($update->folio === null || $update->businessDate === null) {
            return;
        }

        foreach ($update->liveLines as $line) {
            $this->reverseLine->post($actor, $line, $update->businessDate, null);
        }

        $this->postFacilityBooking->correct($actor, $property, $booking, $update->folio, CarbonImmutable::parse($update->businessDate));
    }
}
