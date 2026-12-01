<?php

namespace App\Services\Pos;

use App\Enums\PosAvailability;
use App\Enums\PosPricingType;

/**
 * The part of a register menu a guest can order from a Table or Room QR: fixed-price items (not sold by weight),
 * including optional/required modifier groups and combos whose options are available for QR ordering.
 * Reads and shapes only. Prices and sold-out flags are the snapshot's.
 */
class QrMenu
{
    /**
     * @param  list<array<string, mixed>>  $categories  The `categories` of an OutletMenuSnapshot.
     * @return list<array<string, mixed>>
     */
    public function __invoke(array $categories): array
    {
        $orderable = [];

        foreach ($categories as $category) {
            $items = [];

            foreach ($category['items'] as $item) {
                if ((bool) ($item['soldByWeight'] ?? false)) {
                    continue;
                }

                $variants = $this->variants($item['variants']);

                if ($variants === []) {
                    continue;
                }

                $modifierGroups = $this->modifierGroups($item['modifierGroups'] ?? []);

                if ($modifierGroups === null) {
                    continue;
                }

                $isCombo = (bool) ($item['isCombo'] ?? false);
                $comboSlots = $isCombo ? $this->comboSlots($item['comboSlots'] ?? []) : [];

                if ($isCombo && ($comboSlots === null || $comboSlots === [])) {
                    continue;
                }

                $items[] = [
                    'id' => $item['id'],
                    'name' => $item['name'],
                    'description' => $item['description'] ?? null,
                    'translations' => $item['translations'] ?? null,
                    'imageUrl' => $item['imageUrl'] ?? null,
                    'isCombo' => $isCombo,
                    'variants' => $variants,
                    'modifierGroups' => $modifierGroups,
                    'comboSlots' => $comboSlots ?? [],
                ];
            }

            if ($items !== []) {
                $orderable[] = [
                    'id' => $category['id'],
                    'name' => $category['name'],
                    'translations' => $category['translations'] ?? null,
                    'items' => $items,
                ];
            }
        }

        return $orderable;
    }

    /**
     * @param  list<array<string, mixed>>  $variants
     * @return list<array{id: int, name: string, price: string, soldOut: bool}>
     */
    private function variants(array $variants): array
    {
        $rows = [];

        foreach ($variants as $variant) {
            if (($variant['pricingType'] ?? PosPricingType::Fixed->value) === PosPricingType::Variable->value) {
                continue;
            }

            if (($variant['availability'] ?? PosAvailability::All->value) !== PosAvailability::All->value) {
                continue;
            }

            $rows[] = [
                'id' => $variant['id'],
                'name' => $variant['name'],
                'price' => $variant['price'],
                'soldOut' => (bool) $variant['soldOut'],
            ];
        }

        return $rows;
    }

    /**
     * Filter modifier groups for QR ordering. Returns null when a required group has no QR-available choices.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>|null
     */
    private function modifierGroups(array $groups): ?array
    {
        $shaped = [];

        foreach ($groups as $group) {
            $options = array_values(array_map(
                fn (array $option): array => [
                    'id' => $option['id'],
                    'name' => $option['name'],
                    'translations' => $option['translations'] ?? null,
                    'priceDelta' => $option['priceDelta'],
                ],
                array_filter(
                    $group['options'] ?? [],
                    fn (array $option): bool => ($option['availability'] ?? PosAvailability::All->value) === PosAvailability::All->value,
                ),
            ));

            $minSelect = (int) ($group['minSelect'] ?? 0);
            $maxPerOption = max(1, (int) ($group['maxPerOption'] ?? 1));

            if ($minSelect > 0 && count($options) * $maxPerOption < $minSelect) {
                return null;
            }

            if ($options === []) {
                continue;
            }

            $shaped[] = [
                'id' => $group['id'],
                'name' => $group['name'],
                'translations' => $group['translations'] ?? null,
                'minSelect' => $minSelect,
                'maxSelect' => $group['maxSelect'] === null ? null : (int) $group['maxSelect'],
                'maxPerOption' => $maxPerOption,
                'freeIncludedCount' => (int) ($group['freeIncludedCount'] ?? 0),
                'options' => $options,
            ];
        }

        return $shaped;
    }

    /**
     * Filter combo slots for QR ordering. Returns null when a required slot cannot be satisfied.
     *
     * @param  list<array<string, mixed>>  $slots
     * @return list<array<string, mixed>>|null
     */
    private function comboSlots(array $slots): ?array
    {
        $shaped = [];

        foreach ($slots as $slot) {
            $options = array_values(array_map(
                fn (array $option): array => [
                    'variantId' => $option['variantId'],
                    'name' => $option['name'],
                    'upcharge' => $option['upcharge'],
                ],
                array_filter(
                    $slot['options'] ?? [],
                    fn (array $option): bool => ($option['availability'] ?? PosAvailability::All->value) === PosAvailability::All->value,
                ),
            ));

            $min = (int) ($slot['min'] ?? 1);

            if (count($options) < $min) {
                return null;
            }

            $shaped[] = [
                'id' => $slot['id'],
                'name' => $slot['name'],
                'min' => $min,
                'max' => (int) ($slot['max'] ?? 1),
                'options' => $options,
            ];
        }

        return $shaped;
    }
}
