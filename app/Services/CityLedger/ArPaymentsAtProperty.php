<?php

namespace App\Services\CityLedger;

use App\Enums\PaymentMethodType;
use App\Models\ArPayment;
use App\Models\Property;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The city ledger payments a property received money from, with its own part of each. A payment matched to the invoice of an
 * agent trip is shared between the lodges (`ar_allocation_shares`): the other lodges have their shares, and the property
 * that recorded the payment has the rest, credit included. The parts of all lodges add up to the payment. It writes
 * nothing. See docs/15-city-ledger/03-ar-payments.md.
 */
class ArPaymentsAtProperty
{
    /**
     * A payment that went to other lodges in full is left out. A voided payment has no active allocation, so it stays whole
     * at the property that recorded it.
     *
     * @param  Closure(Builder<ArPayment>): mixed  $filter  Narrows the payments, such as by date
     * @return Collection<int, array{payment: ArPayment, amount: string}>
     */
    public function get(Property $property, Closure $filter): Collection
    {
        return $this->query($property)
            ->tap($filter)
            ->with(['allocations' => fn ($allocations) => $allocations->active()->with('shares')])
            ->get()
            ->toBase()
            ->map(fn (ArPayment $payment): array => ['payment' => $payment, 'amount' => $this->amount($property, $payment)])
            ->reject(fn (array $row): bool => BigDecimal::of($row['amount'])->isZero())
            ->values();
    }

    /**
     * The payments the property recorded, and those of another lodge with an active share for it. Credit brought from the old
     * system is left out: no property received that money here, and it has no receipt number.
     *
     * @return Builder<ArPayment>
     */
    public function query(Property $property): Builder
    {
        return ArPayment::query()
            ->whereHas('paymentMethod', fn ($methods) => $methods->where('type', '!=', PaymentMethodType::OldSystem->value))
            ->where(fn (Builder $payments) => $payments
                ->where('property_id', $property->id)
                ->orWhereHas('allocations', fn ($allocations) => $allocations
                    ->active()
                    ->whereHas('shares', fn ($shares) => $shares->where('property_id', $property->id))));
    }

    private function amount(Property $property, ArPayment $payment): string
    {
        $shares = $payment->allocations->flatMap->shares;

        if ($payment->property_id !== $property->id) {
            return (string) BigDecimal::sum('0.00', ...$shares->where('property_id', $property->id)->pluck('amount')->all());
        }

        return (string) BigDecimal::of($payment->amount)->minus(BigDecimal::sum('0.00', ...$shares->where('property_id', '<>', $property->id)->pluck('amount')->all()));
    }
}
