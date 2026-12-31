<?php

namespace App\Services\Folio;

use App\Enums\TaxRateType;
use App\Enums\TransactionKind;
use App\Models\FolioLine;
use App\Models\Tax;
use App\Models\UnitNight;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Adds up what the folios hold for charged nights, without and with percentage taxes. Every line of a night counts,
 * reversals too, so a corrected, moved or split night gives what is left of it. Only the charge lines name the night as
 * their source: discounts and taxes are found under them, and the reversal of a single tax line through the line it
 * reverses. It only reads.
 */
class PostedNightAmounts
{
    /**
     * @param  EloquentCollection<int, UnitNight>  $nights
     * @param  Collection<int, Tax>  $propertyTaxes
     * @return array{amounts: array<int, StayAmount>, taxes: list<Tax>} The amounts of the charged nights by night id, and
     *                                                                  the percentage taxes they hold.
     */
    public function for(EloquentCollection $nights, Collection $propertyTaxes): array
    {
        $lines = FolioLine::query()
            ->where('source_type', (new UnitNight)->getMorphClass())
            ->whereIn('source_id', $nights->modelKeys())
            ->get();
        $charged = $lines->filter(fn (FolioLine $line): bool => $line->idempotency_key === 'night:'.$line->source_id)->pluck('source_id')->flip();
        $lines = $lines->filter(fn (FolioLine $line): bool => $charged->has($line->source_id));
        $percentTaxes = $propertyTaxes->where('rate_type', TaxRateType::Percent)->keyBy('transaction_code_id');
        $zero = BigDecimal::zero();
        $excluding = $charged->map(fn (): BigDecimal => $zero)->all();
        $taxSums = [];
        /** @var array<int, int> $nightOf The night id by line id. */
        $nightOf = [];

        while ($lines->isNotEmpty()) {
            foreach ($lines as $line) {
                $nightId = $line->source_type === (new UnitNight)->getMorphClass()
                    ? (int) $line->source_id
                    : $nightOf[$line->parent_line_id ?? 0] ?? $nightOf[$line->reversal_of_id ?? 0] ?? null;

                if ($nightId === null) {
                    continue;
                }

                $nightOf[$line->id] = $nightId;

                if (in_array($line->kind, [TransactionKind::Charge, TransactionKind::Adjustment], true)) {
                    $excluding[$nightId] = $excluding[$nightId]->plus($line->amount);
                } elseif ($line->kind === TransactionKind::Tax && $percentTaxes->has($line->transaction_code_id)) {
                    $taxSums[$line->transaction_code_id][$nightId] = ($taxSums[$line->transaction_code_id][$nightId] ?? $zero)->plus($line->amount);
                }
            }

            $lines = $this->under($lines->modelKeys(), array_keys($nightOf));
        }

        $amounts = [];

        foreach ($excluding as $nightId => $amount) {
            $including = array_reduce($taxSums, fn (BigDecimal $sum, array $byNight): BigDecimal => $sum->plus($byNight[$nightId] ?? $zero), $amount);
            $amounts[$nightId] = new StayAmount((string) $amount->toScale(2), (string) $including->toScale(2));
        }

        $held = array_filter($taxSums, fn (array $byNight): bool => array_any($byNight, fn (BigDecimal $sum): bool => ! $sum->isZero()));

        return ['amounts' => $amounts, 'taxes' => array_values($percentTaxes->only(array_keys($held))->all())];
    }

    /**
     * The lines directly under the given lines, or reversing them, that were not read yet.
     *
     * @param  array<int, int>  $lineIds
     * @param  list<int>  $readIds
     * @return EloquentCollection<int, FolioLine>
     */
    private function under(array $lineIds, array $readIds): EloquentCollection
    {
        return FolioLine::query()
            ->where(fn (Builder $lines) => $lines->whereIn('parent_line_id', $lineIds)->orWhereIn('reversal_of_id', $lineIds))
            ->whereNotIn('id', $readIds)
            ->get();
    }
}
