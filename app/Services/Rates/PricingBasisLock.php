<?php

namespace App\Services\Rates;

use App\Enums\BookingHoldStatus;
use App\Enums\GatewayPaymentStatus;
use App\Enums\PricingBasis;
use App\Enums\PropertyStatus;
use App\Models\BookingHoldLine;
use App\Models\ConciergeQuote;
use App\Models\DynamicRateSetting;
use App\Models\FacilityBooking;
use App\Models\GatewayPayment;
use App\Models\RatePlan;
use App\Models\RatePlanPackageLeg;
use App\Models\ReservationUnit;
use App\Models\RoomType;
use App\Models\UnitNight;
use App\Services\Channels\ChannelArchiveGuard;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Why a plan's pricing type cannot change. Only a plan that nothing uses yet can change it: a booking, a quote or another
 * plan would otherwise point to a plan that is priced another way. See docs/08-rates/01-rate-plans.md#change-the-pricing-type.
 */
class PricingBasisLock
{
    /** The pricing types a plan can leave and enter. */
    public const array CHANGEABLE = [PricingBasis::PerRoom, PricingBasis::PerGuest, PricingBasis::Package];

    /** How long after a hold expires a bank can still confirm its payment, so the plan stays locked. */
    private const int LATE_PAYMENT_HOURS = 24;

    public function __construct(private ChannelArchiveGuard $channelGuard) {}

    /**
     * The staff message that says why the pricing type is fixed, or null when it can change.
     */
    public function message(RatePlan $plan): ?string
    {
        return match (true) {
            $plan->archived_at !== null => __(':name is archived. Restore it before editing.', ['name' => $plan->name]),
            ! in_array($plan->pricing_basis, self::CHANGEABLE, true) => __('The pricing type of a :type plan cannot change.', ['type' => $plan->pricing_basis->label()]),
            $plan->fixed_nights === 0 => __('The pricing type of a day tour cannot change.'),
            $this->isBooked($plan) => __('This plan has bookings, so its pricing type cannot change. Cancelled bookings count too.'),
            $this->isOnHold($plan) => __('A guest is booking this plan online now. Try again later.'),
            $this->awaitsPayment($plan) => __('A guest started to pay for this plan online, and the bank can still confirm it. Try again within :hours hours.', ['hours' => self::LATE_PAYMENT_HOURS]),
            $this->isQuoted($plan) => __('A guest has an open quote for this plan. Try again after the quote expires.'),
            default => $this->planMessage($plan) ?? $this->channelGuard->ratePlanMessage($plan) ?? $this->dynamicRatesMessage($plan),
        };
    }

    /**
     * The staff message when the plan sells active room types that the new pricing type cannot sell, or null when it sells none.
     */
    public function roomTypeMessage(RatePlan $plan, PricingBasis $basis): ?string
    {
        $names = $plan->roomTypes()->active()->ordered()->get()
            ->reject(fn (RoomType $roomType): bool => $basis->fits($roomType->sell_unit))
            ->pluck('name');

        return $names->isEmpty() ? null : __('A :type plan cannot sell :names. Remove it from the Room types tab first.', [
            'type' => $basis->label(),
            'names' => $this->join($names),
        ]);
    }

    /**
     * Whether the plan is priced another way now than when `$plan` was read. Call it after you save a row that points to the
     * plan: from then on the foreign key keeps `ChangeRatePlanBasis` waiting, and its lock check then finds the new row.
     */
    public function changedSince(RatePlan $plan): bool
    {
        $current = RatePlan::query()->findOrFail($plan->id, ['id', 'pricing_basis', 'package_unit']);

        return $current->pricing_basis !== $plan->pricing_basis || $current->package_unit !== $plan->package_unit;
    }

    /**
     * Bookings in any status count, because a cancelled booking still shows its plan.
     */
    private function isBooked(RatePlan $plan): bool
    {
        return ReservationUnit::query()->where('rate_plan_id', $plan->id)->exists()
            || UnitNight::query()->where('rate_plan_id', $plan->id)->exists()
            || FacilityBooking::query()->where('tour_rate_plan_id', $plan->id)->exists();
    }

    private function isOnHold(RatePlan $plan): bool
    {
        return BookingHoldLine::query()->where('rate_plan_id', $plan->id)->whereHas('hold', fn ($hold) => $hold->open())->exists();
    }

    /**
     * An expired hold whose order is not paid yet. A late payment books it, so the plan must still price the stay the same way.
     */
    private function awaitsPayment(RatePlan $plan): bool
    {
        return BookingHoldLine::query()->where('rate_plan_id', $plan->id)
            ->whereHas('hold', fn ($hold) => $hold
                ->whereIn('status', [BookingHoldStatus::Held, BookingHoldStatus::Expired])
                ->where('expires_at', '>', now()->subHours(self::LATE_PAYMENT_HOURS))
                ->whereIn('id', GatewayPayment::query()->whereIn('status', [GatewayPaymentStatus::Created, GatewayPaymentStatus::Failed])->select('booking_hold_id')))
            ->exists();
    }

    private function isQuoted(RatePlan $plan): bool
    {
        return ConciergeQuote::query()->where('rate_plan_id', $plan->id)->where('expires_at', '>', now())->exists();
    }

    /**
     * Archived plans count too: once restored, they would use a plan priced another way.
     */
    private function planMessage(RatePlan $plan): ?string
    {
        if ($plan->parent_rate_plan_id !== null) {
            return __('This plan follows :name, so its pricing type cannot change.', ['name' => $plan->loadMissing('parent')->parent->name]);
        }

        // The setup wizard archives a follower it drops, and the same save can change the plan it followed.
        $isOnboarding = $plan->loadMissing('property')->property->status === PropertyStatus::Onboarding;
        $followers = $this->names(RatePlan::query()
            ->where('parent_rate_plan_id', $plan->id)
            ->when($isOnboarding, fn ($query) => $query->active())
            ->ordered()->get());

        if ($followers->isNotEmpty()) {
            return __('Plans that follow this plan: :names. Its pricing type cannot change.', ['names' => $this->join($followers)]);
        }

        $partners = RatePlanPackageLeg::query()->where('partner_rate_plan_id', $plan->id)->with('ratePlan.property')->orderBy('id')->get()
            ->map(fn (RatePlanPackageLeg $leg): string => __(':plan at :property', ['plan' => $leg->ratePlan->name, 'property' => $leg->ratePlan->property->name]))
            ->unique();

        if ($partners->isNotEmpty()) {
            return __('Packages with a stay on this plan: :names. Remove it from their itinerary first.', ['names' => $this->join($partners)]);
        }

        $extraNights = $this->names(RatePlan::query()
            ->where(fn ($query) => $query->where('extra_night_rate_plan_id', $plan->id)->orWhere('extra_bed_night_rate_plan_id', $plan->id))
            ->ordered()->get());

        if ($extraNights->isNotEmpty()) {
            return __('Packages that use this plan for extra nights: :names. Pick another plan there first.', ['names' => $this->join($extraNights)]);
        }

        $groupRates = $this->names(RatePlan::query()->where('group_rate_plan_id', $plan->id)->ordered()->get());

        return $groupRates->isEmpty()
            ? null
            : __('Plans that use this plan as their group rate: :names. Pick another plan there first.', ['names' => $this->join($groupRates)]);
    }

    private function dynamicRatesMessage(RatePlan $plan): ?string
    {
        $listed = DynamicRateSetting::query()->where('property_id', $plan->property_id)
            ->whereHas('ratePlans', fn ($plans) => $plans->whereKey($plan->id))
            ->exists();

        return $listed ? __('Dynamic rates use this plan. Remove it there first.') : null;
    }

    /**
     * @param  Collection<int, RatePlan>  $plans
     * @return Collection<int, string>
     */
    private function names(Collection $plans): Collection
    {
        return $plans->toBase()->map(fn (RatePlan $plan): string => $plan->archived_at === null ? $plan->name : __(':name (archived)', ['name' => $plan->name]));
    }

    /**
     * @param  Collection<int, string>  $names
     */
    private function join(Collection $names): string
    {
        return Arr::join($names->values()->all(), ', ', __(' and '));
    }
}
