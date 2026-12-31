<?php

namespace App\Services\Packages;

use App\Data\Rates\PricePartsPreviewData;
use App\Enums\SystemTransactionCode;
use App\Enums\TaxRateType;
use App\Models\ChargeItem;
use App\Models\Facility;
use App\Models\Property;
use App\Models\RatePlan;
use App\Models\Tax;
use App\Models\TransactionCode;
use App\Services\Catalogues\TaxCalculator;
use Brick\Money\Money;

/**
 * The split of the prices on the Pricing tab before they are saved, so staff can compare a row with their price sheet.
 * Percent taxes only: a flat tax is per room night, and a tax for foreign guests depends on the guest. The hotel's own
 * part is taxed as rooms are, or as the tour's facility is. See docs/09-packages/06-price-parts.md#preview.
 */
class PricePartsPreview
{
    public function __construct(private TaxCalculator $taxCalculator) {}

    /**
     * @param  list<array{amount: string|null, parts: list<array{charge_item_id: int|null, amount: string|null}>}>  $rows
     * @return list<PricePartsPreviewData|null> Null for a row with no price yet, or whose parts are more than its price.
     */
    public function rows(Property $property, RatePlan $plan, array $rows): array
    {
        $currency = $property->settings->currency->getCurrencyCode();
        $taxes = $property->taxes()->where('enabled', true)->where('rate_type', TaxRateType::Percent)->where('foreign_guests_only', false)->with('applicableTransactionCodes:id')->get();
        $codeIds = ChargeItem::query()->where('property_id', $property->id)->pluck('transaction_code_id', 'id');
        $ownCodeId = $plan->fixed_nights === 0 && $plan->tour_facility_id !== null
            ? Facility::query()->with('chargeItem')->find($plan->tour_facility_id)?->chargeItem->transaction_code_id
            : TransactionCode::query()->where('property_id', $property->id)->where('system_key', SystemTransactionCode::RoomRevenue->value)->value('id');
        $calculate = fn (?int $codeId, Money $amount) => $this->taxCalculator->calculateWithTaxes($property, $taxes->filter(fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $codeId)), $amount, '1', null);
        $previews = [];

        foreach ($rows as $row) {
            if ($row['amount'] === null) {
                $previews[] = null;

                continue;
            }

            $price = Money::of($row['amount'], $currency);
            $own = $price;
            $results = [];

            foreach ($row['parts'] as $part) {
                $amount = Money::of($part['amount'] ?? 0, $currency);
                $own = $own->minus($amount);
                $results[] = $calculate($part['charge_item_id'] === null ? null : $codeIds->get($part['charge_item_id']), $amount);
            }

            if ($own->isNegative()) {
                $previews[] = null;

                continue;
            }

            $ownResult = $calculate($ownCodeId, $own);
            $results[] = $ownResult;
            $total = Money::zero($currency);
            $net = Money::zero($currency);

            foreach ($results as $result) {
                $total = $total->plus($result->grossAmount ?? 0);
                $net = $net->plus($result->netAmount ?? 0);
            }

            $previews[] = new PricePartsPreviewData((string) ($ownResult->netAmount ?? $own)->getAmount(), (string) $total->minus($net)->getAmount(), (string) $total->getAmount());
        }

        return $previews;
    }
}
