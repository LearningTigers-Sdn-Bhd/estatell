<?php

namespace App\Services\OwnerStatements;

use App\Enums\PropertyCostCategory;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The report figures of a statement that follow from its lines: costs by category, and who carries the costs. Read from
 * the lines, so an issued statement shows them without a change to its snapshot.
 *
 * @phpstan-import-type SnapshotLine from \App\Data\OwnerStatements\OwnerStatementData
 */
final class StatementBreakdown
{
    /**
     * Costs of all units added up by category: the usual categories always, the rest only when they have an
     * amount, then the property's own categories, with Other last.
     *
     * @param  list<SnapshotLine>  $lines
     * @return list<array{category: string, label: string, amount: string}>
     */
    public static function expenses(array $lines): array
    {
        $sums = [];
        foreach ($lines as $line) {
            foreach ($line['costs'] as $cost) {
                $sums[$cost['category']] = ($sums[$cost['category']] ?? BigDecimal::zero())->plus($cost['amount']);
            }
        }

        $rows = [];
        foreach (PropertyCostCategory::cases() as $category) {
            $amount = $sums[$category->value] ?? BigDecimal::zero();
            if ($category->onEveryStatement() || $amount->isGreaterThan(0)) {
                $rows[] = ['category' => $category->value, 'label' => $category->label(), 'amount' => (string) $amount->toScale(2)];
            }
            unset($sums[$category->value]);
        }

        ksort($sums, SORT_STRING);
        foreach ($sums as $name => $amount) {
            // PHP turns a numeric name such as "2027" into an integer key.
            $rows[] = ['category' => (string) $name, 'label' => (string) $name, 'amount' => (string) $amount->toScale(2)];
        }

        $isOther = fn (array $row): bool => $row['category'] === PropertyCostCategory::Other->value;

        return [...array_values(array_filter($rows, fn (array $row): bool => ! $isOther($row))), ...array_values(array_filter($rows, $isOther))];
    }

    /**
     * What the owner carries and what the operator carries. The owner's revenue is their share of the revenue; the
     * owner's costs are what is left of it before their amount, so the three always add up to the cent.
     *
     * @param  list<SnapshotLine>  $lines
     * @return array{ownerRevenue: string, ownerCosts: string, hostCosts: string}
     */
    public static function borne(array $lines): array
    {
        $ownerRevenue = $ownerCosts = $hostCosts = BigDecimal::zero();
        foreach ($lines as $line) {
            $revenue = BigDecimal::of($line['revenue'])->multipliedBy($line['share_percent'])->dividedBy(100, 2, RoundingMode::HalfUp);
            $owner = $revenue->minus($line['owner_amount']);
            $ownerRevenue = $ownerRevenue->plus($revenue);
            $ownerCosts = $ownerCosts->plus($owner);
            $hostCosts = $hostCosts->plus(BigDecimal::of($line['costs_total'])->minus($owner));
        }

        return ['ownerRevenue' => (string) $ownerRevenue->toScale(2), 'ownerCosts' => (string) $ownerCosts->toScale(2), 'hostCosts' => (string) $hostCosts->toScale(2)];
    }

    /** The owner's amount shared over the units on the statement, so owners of several units compare them. */
    public static function perUnit(string $ownerAmount, int $units): string
    {
        return (string) BigDecimal::of($ownerAmount)->dividedBy(max($units, 1), 2, RoundingMode::HalfUp);
    }
}
