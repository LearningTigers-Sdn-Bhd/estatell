<?php

namespace App\Services\Folio;

use App\Enums\TransactionKind;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Puts the percentage taxes of a charge on its own row, for the tax columns of a proforma. The ledger holds one tax for a
 * charge after its discounts, so each discount row takes its share and the charge row keeps the rest: the rows always add
 * up to the tax charged. The ledger does not keep the rate, so the tax's rate of today prints only when it explains the
 * amount. It reads nothing from the database. See docs/12-reservations/08-booking-summary.md#tax-columns.
 */
class DocumentLineTaxes
{
    /** How far a tax row may be from its rate: the cent of rounding and the cent an inclusive tax takes to add up. */
    private const string TOLERANCE = '0.02';

    /**
     * @param  list<DocumentRow>  $rows  Without payments and reversal pairs.
     * @return list<DocumentRow> The same rows, each charge and discount with its `lineTax`.
     */
    public function apply(array $rows): array
    {
        $byKey = [];

        foreach ($rows as $index => $row) {
            if ($row->source !== null) {
                $byKey[$row->source->key] = $index;
            }
        }

        $members = $taxes = [];

        foreach ($rows as $index => $row) {
            $root = $this->root($rows, $byKey, $index);

            if ($row->kind !== TransactionKind::Tax) {
                $members[$root][] = $index;
            } elseif ($row->tax?->rate !== null && $root !== $index) {
                $taxes[$root][$row->tax->id][] = $row;
            }
        }

        foreach ($members as $root => $indexes) {
            $familyTaxes = $taxes[$root] ?? [];
            ksort($familyTaxes);

            foreach ($this->shares($rows, $root, $indexes, $familyTaxes) as $index => $lineTax) {
                $rows[$index] = $rows[$index]->withLineTax($lineTax);
            }
        }

        return array_values($rows);
    }

    /**
     * The charge a row belongs to, or the row itself when it has no parent on the document.
     *
     * @param  list<DocumentRow>  $rows
     * @param  array<string, int>  $byKey
     */
    private function root(array $rows, array $byKey, int $index): int
    {
        while (($parent = $rows[$index]->source?->parentKey) !== null && isset($byKey[$parent])) {
            $index = $byKey[$parent];
        }

        return $index;
    }

    /**
     * @param  array<int, DocumentRow>  $rows
     * @param  list<int>  $indexes  The charge and its discounts.
     * @param  array<int, non-empty-list<DocumentRow>>  $taxes  By tax id.
     * @return array<int, DocumentLineTax> By row index.
     */
    private function shares(array $rows, int $root, array $indexes, array $taxes): array
    {
        $net = $this->sum(array_map(fn (int $index): DocumentRow => $rows[$index], $indexes));
        $amounts = array_fill_keys($indexes, BigDecimal::zero());
        $rates = [];

        foreach ($taxes as $taxRows) {
            $charged = $this->sum($taxRows);
            $rate = BigDecimal::of((string) $taxRows[0]->tax?->rate);
            $explained = $net->multipliedBy($rate)->dividedBy(100, 6, RoundingMode::HalfUp)->minus($charged)->abs()
                ->isLessThanOrEqualTo(BigDecimal::of(self::TOLERANCE)->multipliedBy(count($taxRows)));
            $rates[] = $explained ? $rate->strippedOfTrailingZeros().'%' : null;
            $rest = $charged;

            foreach ($indexes as $index) {
                if ($index === $root) {
                    continue;
                }

                $share = match (true) {
                    $explained => BigDecimal::of($rows[$index]->amount)->multipliedBy($rate)->dividedBy(100, 2, RoundingMode::HalfUp),
                    $net->isZero() => BigDecimal::zero(),
                    default => BigDecimal::of($rows[$index]->amount)->multipliedBy($charged)->dividedBy($net, 2, RoundingMode::HalfUp),
                };
                $amounts[$index] = $amounts[$index]->plus($share);
                $rest = $rest->minus($share);
            }

            $amounts[$root] = $amounts[$root]->plus($rest);
        }

        $label = $rates === [] || in_array(null, $rates, true) ? null : implode(' + ', $rates);
        $result = [];

        foreach ($indexes as $index) {
            $row = $rows[$index];
            $result[$index] = new DocumentLineTax($row->packageGuests ?? max(1, $row->quantity), (string) BigDecimal::of($row->amount)->toScale(2), $label, (string) $amounts[$index]->toScale(2));
        }

        return $result;
    }

    /**
     * @param  list<DocumentRow>  $rows
     */
    private function sum(array $rows): BigDecimal
    {
        return array_reduce($rows, fn (BigDecimal $carry, DocumentRow $row): BigDecimal => $carry->plus($row->amount), BigDecimal::zero());
    }
}
