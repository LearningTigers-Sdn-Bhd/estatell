<?php

namespace App\Services\Folio;

use App\Enums\PricingBasis;
use App\Enums\StayType;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Models\Property;
use App\Models\RatePlanInclusion;
use App\Models\ReservationUnit;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Models\UnitNight;
use App\Services\Catalogues\UnknownNationalityTaxes;
use App\Services\Reservations\UnitNationality;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Works out what each night of a unit costs without and with percentage taxes, for the Units tab. A charged night reads
 * its folio lines (`PostedNightAmounts`). Any other night uses `NightChargeQuote`, the quote the night audit posts, also
 * when it will never be charged (before go-live, cancelled). A day use block always uses `DayUseChargeQuote`. Discounts
 * are taken off, inclusions are added with their own taxes, and a flat tax (Tourism tax) is in neither amount. While
 * the nationality is missing the foreign-guest taxes are left out (`UnknownNationalityTaxes`). It writes nothing.
 */
class UnitStayAmountsQuote
{
    public function __construct(
        private NightChargeQuote $nightChargeQuote,
        private DayUseChargeQuote $dayUseChargeQuote,
        private PostedNightAmounts $postedNightAmounts,
        private UnitNationality $unitNationality,
        private UnknownNationalityTaxes $unknownNationalityTaxes,
    ) {}

    public function for(Property $property, ReservationUnit $unit): UnitStayAmounts
    {
        $isDayUse = $unit->stay_type === StayType::DayUse;
        $unit->loadMissing(['discount', 'taxWaivers', ...($isDayUse ? ['dayUse', 'ratePlan.inclusions.chargeItem.transactionCode'] : ['nights.ratePlan.inclusions.chargeItem.transactionCode', 'nights.priceParts.chargeItem.transactionCode'])]);
        $code = TransactionCode::query()
            ->where('property_id', $property->id)
            ->where('system_key', $isDayUse ? SystemTransactionCode::DayUseRevenue->value : SystemTransactionCode::RoomRevenue->value)
            ->first();
        $propertyTaxes = $this->nightChargeQuote->propertyTaxes($property);
        $nationality = $this->unitNationality->forUnits($unit->newCollection([$unit]))[$unit->id];
        $taxes = $this->unknownNationalityTaxes->known($propertyTaxes, $nationality);
        $isForeign = UnitNationality::isForeign($nationality, $property->country_code);
        $percentTaxes = $taxes->filter(fn (Tax $tax): bool => $tax->enabled && $tax->rate_type === TaxRateType::Percent && ($isForeign || ! $tax->foreign_guests_only));

        if ($isDayUse) {
            $stored = $unit->dayUse->amount ?? '0.00';
            $quote = $code === null || $unit->dayUse === null ? null : $this->dayUseChargeQuote->quote($property, $taxes, $unit, $unit->dayUse, $code, $nationality);

            // An entered price is stored on a per-night plan, whose inclusions are not part of the block.
            $inclusions = $unit->ratePlan->pricing_basis === PricingBasis::DayUse ? $unit->ratePlan->inclusions : collect();

            return new UnitStayAmounts([], $this->amount($quote, $stored, $percentTaxes), $this->columns($percentTaxes, $code, $inclusions));
        }

        $nights = $unit->nights->sortBy('date');
        $posted = $this->postedNightAmounts->for($nights, $propertyTaxes);
        $firstId = $nights->first()?->id;
        $amounts = [];

        foreach ($nights as $night) {
            $amounts[$night->id] = $posted['amounts'][$night->id] ?? $this->amount(
                $code === null ? null : $this->nightChargeQuote->quote($property, $taxes, $unit, $night, $night->id === $firstId, $code, $nationality),
                $night->amount,
                $percentTaxes,
            );
        }

        $inclusions = $nights->flatMap(fn (UnitNight $night): Collection => $night->ratePlan->inclusions);

        return new UnitStayAmounts($amounts, $this->total($amounts), $this->columns($percentTaxes, $code, $inclusions, $posted['taxes']));
    }

    /**
     * @param  Collection<int, Tax>  $percentTaxes
     */
    private function amount(?NightQuote $quote, string $stored, Collection $percentTaxes): StayAmount
    {
        if ($quote === null || $quote->isRefused() || $quote->taxRefusal() !== null) {
            return new StayAmount($stored, null);
        }

        $percentIds = $percentTaxes->pluck('id')->all();
        $excluding = BigDecimal::zero();
        $tax = BigDecimal::zero();

        foreach ($quote->charges as $charge) {
            $excluding = $excluding->plus($charge->lineAmount->getAmount());

            foreach ($charge->discounts as $discount) {
                $excluding = $excluding->minus($discount->amount->getAmount());
            }

            foreach ($charge->tax->taxes as $component) {
                if (in_array($component->taxId, $percentIds, true)) {
                    $tax = $tax->plus($component->amount->getAmount());
                }
            }
        }

        return new StayAmount((string) $excluding->toScale(2), (string) $excluding->plus($tax)->toScale(2));
    }

    /**
     * @param  array<int, StayAmount>  $amounts
     */
    private function total(array $amounts): StayAmount
    {
        $excluding = BigDecimal::zero();
        $including = BigDecimal::zero();

        foreach ($amounts as $amount) {
            $excluding = $excluding->plus($amount->excluding);
            $including = $amount->including === null ? null : $including?->plus($amount->including);
        }

        return new StayAmount((string) $excluding->toScale(2), $including === null ? null : (string) $including->toScale(2));
    }

    /**
     * The percentage taxes on the unit's own charge code and its inclusions, and the ones its charged nights hold.
     *
     * @param  Collection<int, Tax>  $percentTaxes
     * @param  Collection<int, RatePlanInclusion>  $inclusions
     * @param  list<Tax>  $postedTaxes
     */
    private function columns(Collection $percentTaxes, ?TransactionCode $code, Collection $inclusions, array $postedTaxes = []): DocumentAmountColumns
    {
        $codeIds = [$code?->id, ...$inclusions->map(fn (RatePlanInclusion $inclusion): int => $inclusion->chargeItem->transaction_code_id)->all()];
        $names = $percentTaxes
            ->filter(fn (Tax $tax): bool => $tax->applicableTransactionCodes->whereIn('id', $codeIds)->isNotEmpty())
            ->concat($postedTaxes)
            ->pluck('code')
            ->unique()
            ->values();

        return new DocumentAmountColumns($names->isNotEmpty(), $names->count() === 1 ? $names->first() : null);
    }
}
