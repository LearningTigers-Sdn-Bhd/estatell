<?php

namespace App\Actions\Pos;

use App\Enums\PosPricingType;
use App\Enums\TransactionKind;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\PosItemVariant;
use App\Models\Property;
use App\Models\TransactionCode;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Bulk-imports POS categories, items, variants, SKUs, barcodes, prices, and optional BM/ZH translations from a CSV
 * file. Matches existing categories by name (case-insensitive), items by category + name, and variants by item + name
 * (or SKU), updating prices/metadata in place or creating new rows atomically inside one transaction.
 */
class ImportPosMenuCsv
{
    /**
     * @return array{createdCategories: int, createdItems: int, updatedItems: int, createdVariants: int, updatedVariants: int, error: ?string}
     */
    public function __invoke(User $actor, Property $property, UploadedFile $file, ?int $defaultTransactionCodeId = null): array
    {
        $chargeCode = TransactionCode::query()
            ->where('property_id', $property->id)
            ->where('kind', TransactionKind::Charge->value)
            ->when($defaultTransactionCodeId !== null, fn ($query) => $query->whereKey($defaultTransactionCodeId))
            ->orderBy('id')
            ->first();

        if ($chargeCode === null) {
            return $this->failed(__('Add at least one Charge transaction code before importing menu items.'));
        }

        $raw = file_get_contents($file->getRealPath());

        if ($raw === false || trim($raw) === '') {
            return $this->failed(__('The uploaded CSV file is empty.'));
        }

        // Strip UTF-8 BOM if present.
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $stream = fopen('php://temp', 'r+b');

        if ($stream === false) {
            return $this->failed(__('Could not read the uploaded CSV file.'));
        }

        fwrite($stream, $raw);
        rewind($stream);

        $headerRow = fgetcsv($stream);

        if (! is_array($headerRow)) {
            fclose($stream);

            return $this->failed(__('The CSV file has no header row.'));
        }

        $headers = array_map(fn (mixed $col): string => strtolower(trim((string) $col)), $headerRow);
        $index = array_flip($headers);

        if (! isset($index['category'], $index['item'], $index['price'])) {
            fclose($stream);

            return $this->failed(__('CSV header must include Category, Item, and Price columns.'));
        }

        $rows = [];
        $rowNum = 1;

        while (($row = fgetcsv($stream)) !== false) {
            $rowNum++;

            if ($row === [null] || count(array_filter($row, fn (mixed $cell): bool => trim((string) $cell) !== '')) === 0) {
                continue;
            }

            $get = fn (string $key): string => isset($index[$key], $row[$index[$key]]) ? trim((string) $row[$index[$key]]) : '';
            $categoryName = $get('category');
            $itemName = $get('item');
            $variantName = $get('variant') !== '' ? $get('variant') : 'Regular';
            $price = $get('price');

            if ($categoryName === '' || $itemName === '') {
                fclose($stream);

                return $this->failed(__('Row :row is missing a Category or Item name.', ['row' => $rowNum]));
            }

            if (! is_numeric($price) || BigDecimal::of($price)->isNegative()) {
                fclose($stream);

                return $this->failed(__('Row :row has an invalid Price ":price".', ['row' => $rowNum, 'price' => $price]));
            }

            $pricingType = strtolower($get('pricing_type')) === PosPricingType::Variable->value
                ? PosPricingType::Variable
                : PosPricingType::Fixed;
            $activeRaw = strtolower($get('active'));
            $active = ! in_array($activeRaw, ['0', 'false', 'no', 'inactive'], true);

            $rows[] = [
                'category' => $categoryName,
                'item' => $itemName,
                'variant' => $variantName,
                'sku' => $get('sku') !== '' ? $get('sku') : null,
                'barcode' => $get('barcode') !== '' ? $get('barcode') : null,
                'price' => BigDecimal::of($price)->toScale(2, RoundingMode::HalfUp)->__toString(),
                'pricing_type' => $pricingType,
                'description' => $get('description') !== '' ? $get('description') : null,
                'active' => $active,
                'category_ms' => $get('category_ms') !== '' ? $get('category_ms') : null,
                'category_zh' => $get('category_zh') !== '' ? $get('category_zh') : null,
                'item_ms' => $get('item_ms') !== '' ? $get('item_ms') : null,
                'item_zh' => $get('item_zh') !== '' ? $get('item_zh') : null,
                'description_ms' => $get('description_ms') !== '' ? $get('description_ms') : null,
                'description_zh' => $get('description_zh') !== '' ? $get('description_zh') : null,
            ];
        }

        fclose($stream);

        if ($rows === []) {
            return $this->failed(__('No menu rows were found below the CSV header.'));
        }

        return DB::transaction(function () use ($actor, $property, $chargeCode, $rows): array {
            $counts = [
                'createdCategories' => 0,
                'createdItems' => 0,
                'updatedItems' => 0,
                'createdVariants' => 0,
                'updatedVariants' => 0,
                'error' => null,
            ];

            $categories = PosCategory::query()
                ->where('property_id', $property->id)
                ->get()
                ->keyBy(fn (PosCategory $c): string => mb_strtolower($c->name));

            foreach ($rows as $row) {
                $catKey = mb_strtolower($row['category']);
                $category = $categories->get($catKey);

                $catTranslations = $this->mergeTranslations($category?->translations, $row['category_ms'], null, $row['category_zh'], null);

                if ($category === null) {
                    $category = new PosCategory;
                    $category->property_id = $property->id;
                    $category->fill([
                        'transaction_code_id' => $chargeCode->id,
                        'name' => $row['category'],
                        'color_token' => 'category-1',
                        'sort_order' => $categories->count(),
                        'active' => true,
                        'translations' => $catTranslations,
                    ])->save();
                    $categories->put($catKey, $category);
                    $counts['createdCategories']++;
                } elseif ($catTranslations !== $category->translations) {
                    $category->forceFill(['translations' => $catTranslations])->save();
                }

                $item = PosItem::query()
                    ->where('property_id', $property->id)
                    ->where('pos_category_id', $category->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($row['item'])])
                    ->first();

                $itemTranslations = $this->mergeTranslations($item?->translations, $row['item_ms'], $row['description_ms'], $row['item_zh'], $row['description_zh']);

                if ($item === null) {
                    $item = new PosItem;
                    $item->property_id = $property->id;
                    $item->fill([
                        'pos_category_id' => $category->id,
                        'name' => $row['item'],
                        'description' => $row['description'],
                        'price_includes_tax' => false,
                        'service_charge_exempt' => false,
                        'sold_by_weight' => false,
                        'sort_order' => 0,
                        'active' => $row['active'],
                        'translations' => $itemTranslations,
                    ])->save();
                    $counts['createdItems']++;
                } else {
                    $item->fill([
                        'description' => $row['description'] ?? $item->description,
                        'active' => $row['active'],
                        'translations' => $itemTranslations,
                    ])->save();
                    $counts['updatedItems']++;
                }

                $variant = PosItemVariant::query()
                    ->where('pos_item_id', $item->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($row['variant'])])
                    ->first();

                if ($variant === null) {
                    $variant = new PosItemVariant;
                    $variant->property_id = $property->id;
                    $variant->pos_item_id = $item->id;
                    $variant->fill([
                        'name' => $row['variant'],
                        'pricing_type' => $row['pricing_type'],
                        'price' => $row['price'],
                        'sku' => $row['sku'],
                        'barcode' => $row['barcode'],
                        'active' => $row['active'],
                    ])->save();
                    $counts['createdVariants']++;
                } else {
                    $variant->fill([
                        'pricing_type' => $row['pricing_type'],
                        'price' => $row['price'],
                        'sku' => $row['sku'] ?? $variant->sku,
                        'barcode' => $row['barcode'] ?? $variant->barcode,
                        'active' => $row['active'],
                    ])->save();
                    $counts['updatedVariants']++;
                }
            }

            activity()->performedOn($property)->causedBy($actor)->event('pos.menu_imported')
                ->withProperties(['property_id' => $property->id, ...$counts])
                ->log('POS menu imported from CSV');

            return $counts;
        });
    }

    /**
     * @param  array<string, array{name?: string|null, description?: string|null}>|null  $existing
     * @return array<string, array{name?: string|null, description?: string|null}>|null
     */
    private function mergeTranslations(?array $existing, ?string $msName, ?string $msDesc, ?string $zhName, ?string $zhDesc): ?array
    {
        $result = $existing ?? [];

        if ($msName !== null || $msDesc !== null) {
            $result['ms'] = array_filter([
                'name' => $msName ?? ($result['ms']['name'] ?? null),
                'description' => $msDesc ?? ($result['ms']['description'] ?? null),
            ], fn (?string $v): bool => $v !== null && $v !== '');
        }

        if ($zhName !== null || $zhDesc !== null) {
            $result['zh'] = array_filter([
                'name' => $zhName ?? ($result['zh']['name'] ?? null),
                'description' => $zhDesc ?? ($result['zh']['description'] ?? null),
            ], fn (?string $v): bool => $v !== null && $v !== '');
        }

        $result = array_filter($result, fn (array $entry): bool => $entry !== []);

        return $result === [] ? null : $result;
    }

    /**
     * @return array{createdCategories: int, createdItems: int, updatedItems: int, createdVariants: int, updatedVariants: int, error: string}
     */
    private function failed(string $message): array
    {
        return [
            'createdCategories' => 0,
            'createdItems' => 0,
            'updatedItems' => 0,
            'createdVariants' => 0,
            'updatedVariants' => 0,
            'error' => $message,
        ];
    }
}
