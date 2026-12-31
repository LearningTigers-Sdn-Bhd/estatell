<?php

namespace App\Services\Packages;

use App\Enums\ArInvoiceStatus;
use App\Enums\SystemTransactionCode;
use App\Models\ArAllocation;
use App\Models\ArInvoice;
use App\Models\FolioLine;
use Brick\Math\BigDecimal;

/**
 * Splits money matched to the AR invoice of an agent trip over the properties it bills. The part of each other property is
 * what `SettleTripToCityLedger` moved from it (its Trip settlement lines), and the rest is the trip lodge's. It knows only
 * amounts, never a tax or a package, and writes nothing. See docs/09-packages/04-cross-property-packages.md#agent-trips.
 */
class TripInvoiceShares
{
    public function __construct(private TripShareSplit $tripShareSplit) {}

    /**
     * The share of each property in a new allocation, by property id, without the properties that take nothing. Credit
     * notes lower every part in proportion, and what each property already received is taken off first. An earlier
     * allocation without shares counts as the trip lodge's. Empty for an invoice that bills one property only.
     *
     * @param  string  $amount  Above 0 and at most what the invoice still owes, as a decimal string
     * @return array<int, string>
     */
    public function forAllocation(ArInvoice $invoice, string $amount): array
    {
        $parts = $this->parts($invoice);

        if (count($parts) < 2) {
            return [];
        }

        $paid = $this->paid($invoice);
        $owed = [];

        foreach ($parts as $propertyId => $part) {
            $owed[] = BigDecimal::max(BigDecimal::zero(), $part->minus($paid[$propertyId] ?? '0'));
        }

        $shares = array_combine(array_keys($parts), $this->tripShareSplit->capped(BigDecimal::of($amount), $owed, 0));

        return array_map(
            fn (BigDecimal $share): string => (string) $share->toScale(2),
            array_filter($shares, fn (BigDecimal $share): bool => $share->isPositive()),
        );
    }

    /**
     * What the invoice bills for each property after its credit notes, by property id, the trip lodge first.
     *
     * @return array<int, BigDecimal>
     */
    private function parts(ArInvoice $invoice): array
    {
        $amount = BigDecimal::of($invoice->amount);
        $moved = $this->moved($invoice);

        if ($moved === []) {
            return [$invoice->property_id => $amount];
        }

        $rest = $amount->minus(BigDecimal::sum(BigDecimal::zero(), ...array_values($moved)));
        $parts = [$invoice->property_id => BigDecimal::max(BigDecimal::zero(), $rest)] + $moved;
        $credited = (string) $invoice->creditNotes()->where('status', '<>', ArInvoiceStatus::Void)->sum('amount');

        return array_combine(array_keys($parts), $this->tripShareSplit->capped($amount->plus($credited), array_values($parts), 0));
    }

    /**
     * The balance each other property moved to the invoice's folio, by property id. A stay at the trip lodge itself moves
     * its balance too, and stays in the trip lodge's part.
     *
     * @return array<int, BigDecimal>
     */
    private function moved(ArInvoice $invoice): array
    {
        if ($invoice->folio_id === null) {
            return [];
        }

        $groups = FolioLine::query()
            ->where('folio_id', $invoice->folio_id)
            ->whereNull('reversal_of_id')
            ->whereNotNull('transfer_group_id')
            ->whereDoesntHave('reversal')
            ->whereHas('transactionCode', fn ($codes) => $codes->where('system_key', SystemTransactionCode::TripSettlement->value))
            ->pluck('amount', 'transfer_group_id');

        if ($groups->isEmpty()) {
            return [];
        }

        $moved = [];
        $sources = FolioLine::query()
            ->whereIn('transfer_group_id', $groups->keys())
            ->where('folio_id', '<>', $invoice->folio_id)
            ->whereNull('reversal_of_id')
            ->with('folio:id,property_id')
            ->orderBy('id')
            ->get(['id', 'folio_id', 'transfer_group_id']);

        foreach ($sources as $source) {
            $propertyId = $source->folio->property_id;

            if ($propertyId !== $invoice->property_id) {
                $moved[$propertyId] = ($moved[$propertyId] ?? BigDecimal::zero())->plus((string) $groups[$source->transfer_group_id]);
            }
        }

        return $moved;
    }

    /**
     * What each property received from the active allocations, by property id.
     *
     * @return array<int, BigDecimal>
     */
    private function paid(ArInvoice $invoice): array
    {
        $paid = [];

        foreach (ArAllocation::query()->where('ar_invoice_id', $invoice->id)->active()->with('shares')->get() as $allocation) {
            $shares = $allocation->shares->isEmpty()
                ? [$invoice->property_id => $allocation->amount]
                : $allocation->shares->pluck('amount', 'property_id')->all();

            foreach ($shares as $propertyId => $share) {
                $paid[$propertyId] = ($paid[$propertyId] ?? BigDecimal::zero())->plus($share);
            }
        }

        return $paid;
    }
}
