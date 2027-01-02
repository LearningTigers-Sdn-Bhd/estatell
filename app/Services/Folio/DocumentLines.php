<?php

namespace App\Services\Folio;

use App\Enums\TransactionKind;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Turns folio rows into what a customer document prints: payments and reversal pairs dropped, lines grouped by
 * unit, equal nights merged, taxes summed and the rounding kept apart. It reads nothing from the database. The booking summary, the folio
 * invoice and the AR invoice all use it. See docs/02-property/05-printing-settings.md#line-grouper.
 */
class DocumentLines
{
    public function __construct(private DocumentLineTaxes $lineTaxes) {}

    /**
     * @param  list<DocumentRow>  $rows  In the order the document prints them. Units keep the order they first appear in.
     */
    public function group(array $rows, DocumentLineOptions $options): DocumentLineGroups
    {
        $rows = $this->withoutPaymentsAndReversals($rows);
        $rounding = $this->sum(array_values(array_filter($rows, fn (DocumentRow $row): bool => $row->rounding)));
        $rows = array_values(array_filter($rows, fn (DocumentRow $row): bool => ! $row->rounding));
        $rows = $options->combineParts ? $this->withCombinedParts($rows) : $rows;
        $rows = $options->taxColumns ? $this->lineTaxes->apply($rows) : $rows;
        $taxRows = array_values(array_filter($rows, fn (DocumentRow $row): bool => $row->kind === TransactionKind::Tax));
        $chargeRows = array_values(array_filter($rows, fn (DocumentRow $row): bool => $row->kind !== TransactionKind::Tax));

        if ($options->amountColumns && ! $options->taxColumns) {
            // Without the tax rows every charge still gets its quantity and total, with no rate.
            $chargeRows = $this->lineTaxes->apply($chargeRows);
        }

        $subtotal = $this->sum($chargeRows);
        $taxes = $this->taxes($taxRows, $options->taxBreakdown);
        $total = $subtotal->plus($this->sum($taxRows))->plus($rounding);

        if ($options->amountColumns && $options->taxBreakdown) {
            $taxes = [...$taxes, ...$this->unchargedTaxes($chargeRows, $taxRows)];
        }

        return new DocumentLineGroups(
            groups: match (true) {
                $options->oneRowPerUnit => $this->perUnit($chargeRows),
                $options->unitOnLines => $this->byUnit($chargeRows, $options->nightlyBreakdown),
                default => $this->byDate($chargeRows, $options->nightlyBreakdown),
            },
            taxes: $taxes,
            chargesSubtotal: (string) $subtotal->toScale(2),
            total: (string) $total->toScale(2),
            taxBreakdown: $options->taxBreakdown,
            showRoomColumn: ! $options->oneRowPerUnit && ! $options->unitOnLines && count(array_unique(array_filter(array_map(fn (DocumentRow $row): ?int => $row->unitId, $chargeRows)))) > 1,
            amountColumns: $options->amountColumns ? $this->amountColumns($chargeRows, $options->taxColumns ? $taxRows : []) : null,
            rounding: $rounding->isZero() ? null : (string) $rounding->toScale(2),
        );
    }

    /**
     * The parts of one price that have the same taxes as one row, so a customer sees one line for each way the price is
     * taxed. The hotel's own part keeps its description, and other parts list their names. Their taxes and discounts
     * follow the row that stays.
     *
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentRow>
     */
    private function withCombinedParts(array $rows): array
    {
        $taxes = [];

        foreach ($rows as $row) {
            if ($row->kind === TransactionKind::Tax && $row->source?->parentKey !== null) {
                $taxes[$row->source->parentKey][] = $row->source->codeId.':'.$row->source->taxId;
            }
        }

        $priceKeys = array_flip(array_filter(array_map(fn (DocumentRow $row): ?string => $row->source?->isPricePart() ? $row->source->priceKey() : null, $rows)));
        $kept = $movedTo = $result = [];

        foreach ($rows as $row) {
            $source = $row->source;

            if ($source === null || $source->parentKey !== null || $row->kind !== TransactionKind::Charge || ! isset($priceKeys[$source->priceKey()])) {
                $result[] = $row;

                continue;
            }

            $own = $taxes[$source->key] ?? [];
            sort($own);
            $group = implode('|', [$source->priceKey(), $row->quantity, ...$own]);

            if (! isset($kept[$group])) {
                $kept[$group] = count($result);
                $result[] = $row;

                continue;
            }

            $first = $result[$kept[$group]];
            $result[$kept[$group]] = $first->withPart($row);
            $movedTo[$source->key] = (string) $first->source?->key;
        }

        return array_map(fn (DocumentRow $row): DocumentRow => isset($movedTo[$row->source?->parentKey]) ? $row->withParent($movedTo[$row->source->parentKey]) : $row, array_values($result));
    }

    /**
     * The taxes that apply to a charge but were not charged, such as a tax for foreign guests on a local guest's stay:
     * they print as 0.00.
     *
     * @param  list<DocumentRow>  $chargeRows
     * @param  list<DocumentRow>  $taxRows
     * @return list<DocumentTaxLine>
     */
    private function unchargedTaxes(array $chargeRows, array $taxRows): array
    {
        $applying = array_replace([], ...array_map(fn (DocumentRow $row): array => $row->applyingTaxes, $chargeRows));
        $charged = array_flip(array_filter(array_map(fn (DocumentRow $row): ?int => $row->tax?->id, $taxRows)));
        $uncharged = array_diff_key($applying, $charged);
        ksort($uncharged);

        return array_values(array_map(fn (string $name): DocumentTaxLine => new DocumentTaxLine($name, '0.00'), $uncharged));
    }

    /**
     * @param  list<DocumentRow>  $chargeRows
     * @param  list<DocumentRow>  $taxRows  Empty without tax columns.
     */
    private function amountColumns(array $chargeRows, array $taxRows): DocumentAmountColumns
    {
        $codes = array_values(array_unique(array_map(
            fn (DocumentRow $row): string => (string) $row->tax?->code,
            array_filter($taxRows, fn (DocumentRow $row): bool => $row->tax?->rate !== null),
        )));

        return new DocumentAmountColumns($chargeRows !== [] && $codes !== [], count($codes) === 1 ? $codes[0] : null);
    }

    /**
     * A reversal and the line it reverses net to 0, so both go. A transfer is a reversal plus a copy, so the copy stays.
     *
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentRow>
     */
    private function withoutPaymentsAndReversals(array $rows): array
    {
        $rows = array_values(array_filter($rows, fn (DocumentRow $row): bool => $row->kind !== TransactionKind::Payment));
        $present = [];

        foreach ($rows as $row) {
            if ($row->lineId !== null) {
                $present[$row->lineId] = true;
            }
        }

        $dropped = [];

        foreach ($rows as $row) {
            if ($row->reversalOfId !== null && isset($present[$row->reversalOfId])) {
                $dropped[$row->reversalOfId] = true;
                $dropped[$row->lineId ?? 0] = true;
            }
        }

        return array_values(array_filter($rows, fn (DocumentRow $row): bool => $row->lineId === null || ! isset($dropped[$row->lineId])));
    }

    /**
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentLineGroup>
     */
    private function byUnit(array $rows, bool $nightly): array
    {
        $units = [];
        $other = [];

        foreach ($rows as $row) {
            if ($row->unitId === null) {
                $other[] = $row;

                continue;
            }

            $units[$row->unitId][] = $row;
        }

        $groups = [];

        foreach ($units as $unitRows) {
            $groups[] = new DocumentLineGroup($unitRows[0]->unitLabel ?? __('Other charges'), $this->lines($unitRows, $nightly));
        }

        if ($other !== []) {
            $groups[] = new DocumentLineGroup(__('Other charges'), $this->lines($other, $nightly));
        }

        return $groups;
    }

    /**
     * The Summary detail level: one row per unit with the sum of its charges and discounts, before tax, then one
     * "Other charges" row for the lines with no unit. The nights are the unit's nightly dates; the dates run from its
     * first row to its last.
     *
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentLineGroup>
     */
    private function perUnit(array $rows): array
    {
        $units = [];
        $other = [];

        foreach ($rows as $row) {
            if ($row->unitId === null) {
                $other[] = $row;

                continue;
            }

            $units[$row->unitId][] = $row;
        }

        $lines = [];

        foreach ($units as $unitRows) {
            $nights = count(array_unique(array_map(
                fn (DocumentRow $row): string => $row->date->toDateString(),
                array_filter($unitRows, fn (DocumentRow $row): bool => $row->nightly),
            )));
            $lines[] = $this->summaryRow($unitRows[0]->unitSummary ?? $unitRows[0]->unitLabel ?? __('Other charges'), $unitRows, $nights);
        }

        if ($other !== []) {
            $lines[] = $this->summaryRow(__('Other charges'), $other, 0);
        }

        return $lines === [] ? [] : [new DocumentLineGroup(null, $lines)];
    }

    /**
     * @param  non-empty-list<DocumentRow>  $rows
     */
    private function summaryRow(string $description, array $rows, int $nights): DocumentLineRow
    {
        $dates = array_map(fn (DocumentRow $row): CarbonImmutable => $row->date, $rows);
        $total = (string) $this->sum($rows)->toScale(2);

        return new DocumentLineRow($description, min($dates), max($dates), $nights, $total, $total, summary: true, tax: $this->summaryTax($rows));
    }

    /**
     * @param  non-empty-list<DocumentRow>  $rows
     */
    private function summaryTax(array $rows): ?DocumentLineTax
    {
        $taxes = array_filter(array_map(fn (DocumentRow $row): ?DocumentLineTax => $row->lineTax, $rows));
        $first = array_shift($taxes);

        return $first === null ? null : array_reduce(
            $taxes,
            fn (DocumentLineTax $sum, DocumentLineTax $tax): DocumentLineTax => $sum->plus($tax, null),
            new DocumentLineTax(null, $first->net, $first->rate, $first->amount),
        );
    }

    /**
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentLineGroup>
     */
    private function byDate(array $rows, bool $nightly): array
    {
        if ($rows === []) {
            return [];
        }

        $indexed = array_map(null, array_keys($rows), $rows);
        usort($indexed, fn (array $a, array $b): int => $a[1]->date <=> $b[1]->date
            ?: strnatcasecmp($a[1]->room ?? '', $b[1]->room ?? '')
            ?: $a[0] <=> $b[0]);
        $rows = array_map(fn (array $pair): DocumentRow => $pair[1], $indexed);

        return [new DocumentLineGroup(null, $this->lines($rows, $nightly))];
    }

    /**
     * One row per line, or with the nightly breakdown off, equal rows on consecutive dates merged. Only nightly rows merge: rows of one
     * unit, kind, description, unit amount and quantity are equal; a price change or a gap in dates starts a new row.
     * On a printed proforma the rate counts too, and the nights of a package sold per guest merge whatever their share of the price.
     *
     * @param  list<DocumentRow>  $rows
     * @return list<DocumentLineRow>
     */
    private function lines(array $rows, bool $nightly): array
    {
        $result = [];
        /** @var array<string, int> $open The index in $result of the run still open for each key. */
        $open = [];

        foreach ($rows as $row) {
            if (! $row->nightly) {
                $result[] = new DocumentLineRow($row->description, $row->date, $row->date, 1, $row->unitAmount, (string) BigDecimal::of($row->amount)->toScale(2), $row->room, tax: $row->lineTax);

                continue;
            }

            $price = match (true) {
                $row->lineTax === null => [$row->unitAmount],
                $row->packageGuests !== null => ['package', $row->packageGuests, $row->lineTax->rate],
                default => [$row->amount, $row->lineTax->rate],
            };
            $key = implode('|', [$row->unitId ?? 0, $row->kind->value, $row->description, $row->quantity, ...$price]);
            $index = $open[$key] ?? null;

            if (! $nightly && $index !== null && $result[$index]->dateTo->addDay()->isSameDay($row->date)) {
                $last = $result[$index];
                $result[$index] = new DocumentLineRow(
                    $last->description,
                    $last->dateFrom,
                    $row->date,
                    $last->nights + 1,
                    $last->unitAmount,
                    (string) BigDecimal::of($last->amount)->plus($row->amount)->toScale(2),
                    $last->room,
                    tax: $row->lineTax === null ? null : $last->tax?->plus($row->lineTax, $row->packageGuests ?? $last->tax->quantity + $row->quantity),
                );

                continue;
            }

            $result[] = new DocumentLineRow($row->description, $row->date, $row->date, 1, $row->unitAmount, (string) BigDecimal::of($row->amount)->toScale(2), $row->room, tax: $row->lineTax);
            $open[$key] = array_key_last($result);
        }

        return array_values($result);
    }

    /**
     * @param  list<DocumentRow>  $taxRows
     * @return list<DocumentTaxLine>
     */
    private function taxes(array $taxRows, bool $perTax): array
    {
        if ($taxRows === []) {
            return [];
        }

        if (! $perTax) {
            return [new DocumentTaxLine(__('Tax'), (string) $this->sum($taxRows)->toScale(2), $this->numbers($taxRows))];
        }

        $sums = [];

        foreach ($taxRows as $row) {
            $sums[$row->description] = ($sums[$row->description] ?? BigDecimal::zero())->plus($row->amount);
        }

        $lines = [];

        foreach ($sums as $label => $amount) {
            $lines[] = new DocumentTaxLine((string) $label, (string) $amount->toScale(2), $this->numbers(array_values(array_filter($taxRows, fn (DocumentRow $row): bool => $row->description === (string) $label))));
        }

        return $lines;
    }

    /**
     * @param  list<DocumentRow>  $taxRows
     * @return list<string>
     */
    private function numbers(array $taxRows): array
    {
        return array_values(array_unique(array_filter(array_map(fn (DocumentRow $row): ?string => $row->taxNumber, $taxRows), filled(...))));
    }

    /**
     * @param  list<DocumentRow>  $rows
     */
    private function sum(array $rows): BigDecimal
    {
        return array_reduce($rows, fn (BigDecimal $carry, DocumentRow $row): BigDecimal => $carry->plus($row->amount), BigDecimal::zero());
    }
}
