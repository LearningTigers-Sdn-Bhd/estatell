<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\CancelPosPurchaseOrder;
use App\Actions\Pos\ClosePosStocktake;
use App\Actions\Pos\CountPosStocktakeLine;
use App\Actions\Pos\PosActionResult;
use App\Actions\Pos\ReceivePosPurchaseOrder;
use App\Actions\Pos\ReceiveStockPurchase;
use App\Actions\Pos\RecordStockWaste;
use App\Actions\Pos\SavePosIngredient;
use App\Actions\Pos\SavePosPurchaseOrder;
use App\Actions\Pos\SavePosRecipe;
use App\Actions\Pos\SavePosSupplier;
use App\Actions\Pos\SendLowStockAlerts;
use App\Actions\Pos\StartPosStocktake;
use App\Actions\Pos\TransferStock;
use App\Data\Property\CurrencyData;
use App\Enums\PosPurchaseOrderStatus;
use App\Enums\PosStockMovementKind;
use App\Enums\PosStocktakeStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Pos\Concerns\RespondsToPos;
use App\Http\Requests\Pos\CountPosStocktakeLineRequest;
use App\Http\Requests\Pos\ReceivePosPurchaseOrderRequest;
use App\Http\Requests\Pos\ReceiveStockPurchaseRequest;
use App\Http\Requests\Pos\RecordStockWasteRequest;
use App\Http\Requests\Pos\SavePosIngredientRequest;
use App\Http\Requests\Pos\SavePosPurchaseOrderRequest;
use App\Http\Requests\Pos\SavePosRecipeRequest;
use App\Http\Requests\Pos\SavePosSupplierRequest;
use App\Http\Requests\Pos\StartPosStocktakeRequest;
use App\Http\Requests\Pos\StockTransferRequest;
use App\Models\PosIngredient;
use App\Models\PosItemVariant;
use App\Models\PosModifierOption;
use App\Models\PosOutlet;
use App\Models\PosPurchaseOrder;
use App\Models\PosPurchaseOrderLine;
use App\Models\PosRecipe;
use App\Models\PosStocktake;
use App\Models\PosSupplier;
use App\Models\Property;
use App\Services\Pos\PosCsvExport;
use App\Services\Pos\PosStockBalances;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Settings and counting for the back of house: ingredients, variant and modifier-option recipes, what is on hand at an
 * outlet, deliveries, suppliers and purchase orders, waste, transfers, low-stock alerts, and the closing count.
 * Every write is an Action. See docs/34-native-pos/07-inventory-and-recipes.md.
 */
class PosInventoryController extends Controller
{
    use RespondsToPos;

    public function index(Request $request, Property $property, PosStockBalances $balances): Response
    {
        $property->loadMissing('settings');
        $outlets = PosOutlet::query()->where('property_id', $property->id)->where('pos_enabled', true)->orderBy('name')->get();
        $outlet = $outlets->firstWhere('id', (int) $request->query('outlet')) ?? $outlets->first();
        $onHand = $outlet === null ? [] : $balances->forOutlet($outlet->id);
        $stocktake = $outlet === null ? null : PosStocktake::query()->where('pos_outlet_id', $outlet->id)->where('status', PosStocktakeStatus::Draft->value)->with('lines')->latest('id')->first();

        return Inertia::render('settings/pos/inventory', [
            'currency' => CurrencyData::forProperty($property),
            'outlets' => $outlets->map(fn (PosOutlet $row): array => ['value' => (string) $row->id, 'label' => $row->name])->all(),
            'outlet' => $outlet === null ? null : ['id' => $outlet->id, 'name' => $outlet->name],
            'ingredients' => PosIngredient::query()->where('property_id', $property->id)->orderBy('name')->get()->map(fn (PosIngredient $row): array => [
                'id' => $row->id,
                'name' => $row->name,
                'sku' => $row->sku,
                'baseUnit' => $row->base_unit,
                'purchaseUnit' => $row->purchase_unit,
                'ratio' => (string) $row->purchase_to_base_ratio,
                'unitCost' => (string) $row->unit_cost,
                'threshold' => $row->low_stock_threshold === null ? null : (string) $row->low_stock_threshold,
                'active' => $row->active,
                'onHand' => $onHand[$row->id] ?? '0',
            ])->values()->all(),
            'variants' => PosItemVariant::query()->where('property_id', $property->id)->where('active', true)->with(['item', 'recipes'])->orderBy('id')->get()->map(fn (PosItemVariant $variant): array => [
                'id' => $variant->id,
                'name' => $variant->item->name.($variant->name === 'Regular' ? '' : ' · '.$variant->name),
                'recipe' => $variant->recipes->map(fn (PosRecipe $recipe): array => ['ingredientId' => $recipe->pos_ingredient_id, 'quantity' => (string) $recipe->quantity_in_base_unit])->values()->all(),
            ])->values()->all(),
            'modifierOptions' => PosModifierOption::query()->where('property_id', $property->id)->where('active', true)->with(['group', 'recipes'])->orderBy('id')->get()->map(fn (PosModifierOption $option): array => [
                'id' => $option->id,
                'name' => $option->group->name.' · '.$option->name,
                'recipe' => $option->recipes->map(fn (PosRecipe $recipe): array => ['ingredientId' => $recipe->pos_ingredient_id, 'quantity' => (string) $recipe->quantity_in_base_unit])->values()->all(),
            ])->values()->all(),
            'suppliers' => PosSupplier::query()->where('property_id', $property->id)->orderBy('name')->get()->map(fn (PosSupplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'contactName' => $supplier->contact_name,
                'email' => $supplier->email,
                'phone' => $supplier->phone,
                'notes' => $supplier->notes,
                'active' => $supplier->active,
            ])->values()->all(),
            'purchaseOrders' => $outlet === null ? [] : PosPurchaseOrder::query()
                ->where('property_id', $property->id)
                ->where('pos_outlet_id', $outlet->id)
                ->with(['supplier:id,name', 'lines.ingredient:id,name,purchase_unit,base_unit'])
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(fn (PosPurchaseOrder $po): array => [
                    'id' => $po->id,
                    'poNumber' => $po->po_number,
                    'supplierId' => $po->pos_supplier_id,
                    'supplierName' => $po->supplier->name,
                    'status' => $po->status->value,
                    'statusLabel' => $po->status->label(),
                    'statusTone' => $po->status->tone(),
                    'expectedDate' => $po->expected_date?->toDateString(),
                    'note' => $po->note,
                    'createdAt' => $po->created_at?->toIso8601String(),
                    'receivedAt' => $po->received_at?->toIso8601String(),
                    'lines' => $po->lines->map(fn (PosPurchaseOrderLine $line): array => [
                        'id' => $line->id,
                        'ingredientId' => $line->pos_ingredient_id,
                        'ingredientName' => $line->ingredient->name,
                        'purchaseUnit' => $line->ingredient->purchase_unit ?? $line->ingredient->base_unit,
                        'quantityOrdered' => (string) $line->quantity_ordered,
                        'unitCost' => (string) $line->unit_cost,
                        'quantityReceived' => (string) $line->quantity_received,
                    ])->values()->all(),
                ])->values()->all(),
            'stocktake' => $stocktake === null ? null : [
                'id' => $stocktake->id,
                'startedAt' => $stocktake->created_at?->toIso8601String(),
                'note' => $stocktake->note,
                'lines' => $stocktake->lines->map(fn ($line): array => [
                    'ingredientId' => $line->pos_ingredient_id,
                    'counted' => (string) $line->counted_quantity,
                    'countedAt' => $line->counted_at->toIso8601String(),
                ])->values()->all(),
            ],
            'movementKinds' => PosStockMovementKind::options(),
        ]);
    }

    public function storeIngredient(SavePosIngredientRequest $request, Property $property, SavePosIngredient $savePosIngredient): RedirectResponse
    {
        $this->toast($this->saveIngredient($request, $property, $savePosIngredient, null)->refusal, __('Ingredient added.'));

        return back();
    }

    public function updateIngredient(SavePosIngredientRequest $request, Property $property, int $ingredient, SavePosIngredient $savePosIngredient): RedirectResponse
    {
        $model = PosIngredient::query()->where('property_id', $property->id)->findOrFail($ingredient);
        $this->toast($this->saveIngredient($request, $property, $savePosIngredient, $model)->refusal, __('Ingredient saved.'));

        return back();
    }

    public function saveRecipe(SavePosRecipeRequest $request, Property $property, int $variant, SavePosRecipe $savePosRecipe): RedirectResponse
    {
        $model = PosItemVariant::query()->where('property_id', $property->id)->findOrFail($variant);
        $this->toast($savePosRecipe($request->user(), $property, $model, (array) $request->validated('quantities'))->refusal, __('Recipe saved.'));

        return back();
    }

    public function saveModifierRecipe(SavePosRecipeRequest $request, Property $property, int $option, SavePosRecipe $savePosRecipe): RedirectResponse
    {
        $model = PosModifierOption::query()->where('property_id', $property->id)->findOrFail($option);
        $this->toast($savePosRecipe($request->user(), $property, $model, (array) $request->validated('quantities'))->refusal, __('Modifier recipe saved.'));

        return back();
    }

    public function sendLowStockAlert(Request $request, Property $property, int $outlet, SendLowStockAlerts $sendLowStockAlerts): RedirectResponse
    {
        $model = PosOutlet::query()->where('property_id', $property->id)->findOrFail($outlet);
        $count = $sendLowStockAlerts($property, $model, true, $request->user());

        Inertia::flash('toast', $count > 0
            ? ['type' => 'success', 'message' => __('Low-stock alert sent for :count ingredient(s).', ['count' => $count])]
            : ['type' => 'info', 'message' => __('No active ingredients are currently at or below their low-stock threshold.')]);

        return back();
    }

    public function receive(ReceiveStockPurchaseRequest $request, Property $property, int $outlet, ReceiveStockPurchase $receiveStockPurchase): RedirectResponse
    {
        $model = PosOutlet::query()->where('property_id', $property->id)->findOrFail($outlet);
        $ingredient = PosIngredient::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('ingredient_id'));
        $this->toast($receiveStockPurchase($request->user(), $property, $model, $ingredient, (string) $request->validated('quantity'), (string) $request->validated('unit_cost'))->refusal, __('Delivery received.'));

        return back();
    }

    public function waste(RecordStockWasteRequest $request, Property $property, int $outlet, RecordStockWaste $recordStockWaste): RedirectResponse
    {
        $model = PosOutlet::query()->where('property_id', $property->id)->findOrFail($outlet);
        $ingredient = PosIngredient::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('ingredient_id'));
        $this->toast($recordStockWaste($request->user(), $property, $model, $ingredient, (string) $request->validated('quantity'), (string) $request->validated('reason'))->refusal, __('Waste recorded.'));

        return back();
    }

    public function transfer(StockTransferRequest $request, Property $property, TransferStock $transferStock): RedirectResponse
    {
        $ingredient = PosIngredient::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('ingredient_id'));
        $from = PosOutlet::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('from_outlet_id'));
        $to = PosOutlet::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('to_outlet_id'));
        $this->toast($transferStock($request->user(), $property, $ingredient, $from, $to, (string) $request->validated('quantity'))->refusal, __('Stock transferred.'));

        return back();
    }

    public function startStocktake(StartPosStocktakeRequest $request, Property $property, int $outlet, StartPosStocktake $startPosStocktake): RedirectResponse
    {
        $model = PosOutlet::query()->where('property_id', $property->id)->findOrFail($outlet);
        $this->toast($startPosStocktake($request->user(), $property, $model, $request->validated('note'))->refusal, __('Closing count started.'));

        return back();
    }

    public function count(CountPosStocktakeLineRequest $request, Property $property, int $stocktake, int $ingredient, CountPosStocktakeLine $countPosStocktakeLine): RedirectResponse
    {
        $model = PosStocktake::query()->where('property_id', $property->id)->findOrFail($stocktake);
        $item = PosIngredient::query()->where('property_id', $property->id)->findOrFail($ingredient);
        $this->toast($countPosStocktakeLine($request->user(), $property, $model, $item, (string) $request->validated('counted_quantity'), CarbonImmutable::now())->refusal, __('Count saved.'));

        return back();
    }

    public function closeStocktake(Request $request, Property $property, int $stocktake, ClosePosStocktake $closePosStocktake): RedirectResponse
    {
        $model = PosStocktake::query()->where('property_id', $property->id)->findOrFail($stocktake);
        $this->toast($closePosStocktake($request->user(), $property, $model)->refusal, __('Stocktake closed.'));

        return back();
    }

    public function exportStocktake(Property $property, int $stocktake, PosStockBalances $balances, PosCsvExport $csv): StreamedResponse
    {
        $model = PosStocktake::query()->where('property_id', $property->id)->with(['outlet', 'lines.ingredient'])->findOrFail($stocktake);
        $onHand = $balances->forOutlet($model->pos_outlet_id);
        $countedMap = $model->lines->keyBy('pos_ingredient_id');
        $ingredients = PosIngredient::query()->where('property_id', $property->id)->where('active', true)->orderBy('name')->get();

        $rows = [];

        foreach ($ingredients as $ingredient) {
            $line = $countedMap->get($ingredient->id);
            $expected = $line !== null && $line->expected_quantity !== null ? $line->expected_quantity : ($onHand[$ingredient->id] ?? '0');
            $counted = $line === null ? '' : (string) $line->counted_quantity;
            $variance = $line !== null && $line->variance_quantity !== null
                ? $line->variance_quantity
                : ($line === null ? '' : number_format((float) $line->counted_quantity - (float) $expected, 4, '.', ''));

            $rows[] = [
                $ingredient->sku ?? '',
                $ingredient->name,
                $ingredient->base_unit,
                (string) $expected,
                $counted,
                (string) $variance,
                $line?->variance_cost === null ? '' : (string) $line->variance_cost,
            ];
        }

        return $csv->download(
            "pos-stocktake-{$model->outlet->code}-{$model->id}.csv",
            ['SKU', 'Ingredient', 'Unit', 'Expected', 'Counted', 'Variance', 'Variance Cost'],
            $rows,
        );
    }

    public function storeSupplier(SavePosSupplierRequest $request, Property $property, SavePosSupplier $savePosSupplier): RedirectResponse
    {
        $this->toast($savePosSupplier(
            $request->user(),
            $property,
            (string) $request->validated('name'),
            $request->validated('contact_name'),
            $request->validated('email'),
            $request->validated('phone'),
            $request->validated('notes'),
            $request->boolean('active', true),
        )->refusal, __('Supplier added.'));

        return back();
    }

    public function updateSupplier(SavePosSupplierRequest $request, Property $property, int $supplier, SavePosSupplier $savePosSupplier): RedirectResponse
    {
        $model = PosSupplier::query()->where('property_id', $property->id)->findOrFail($supplier);
        $this->toast($savePosSupplier(
            $request->user(),
            $property,
            (string) $request->validated('name'),
            $request->validated('contact_name'),
            $request->validated('email'),
            $request->validated('phone'),
            $request->validated('notes'),
            $request->boolean('active', true),
            $model,
        )->refusal, __('Supplier saved.'));

        return back();
    }

    public function storePurchaseOrder(SavePosPurchaseOrderRequest $request, Property $property, int $outlet, SavePosPurchaseOrder $savePosPurchaseOrder): RedirectResponse
    {
        $outletModel = PosOutlet::query()->where('property_id', $property->id)->findOrFail($outlet);
        $supplier = PosSupplier::query()->where('property_id', $property->id)->findOrFail((int) $request->validated('pos_supplier_id'));
        $status = $request->validated('status') !== null ? PosPurchaseOrderStatus::from((string) $request->validated('status')) : PosPurchaseOrderStatus::Ordered;
        $lines = array_values(array_map(fn (array $row): array => [
            'ingredient_id' => (int) $row['ingredient_id'],
            'quantity_ordered' => (string) $row['quantity_ordered'],
            'unit_cost' => (string) $row['unit_cost'],
        ], (array) $request->validated('lines')));

        $this->toast($savePosPurchaseOrder(
            $request->user(),
            $property,
            $outletModel,
            $supplier,
            $lines,
            $status,
            $request->validated('expected_date'),
            $request->validated('note'),
        )->refusal, __('Purchase order created.'));

        return back();
    }

    public function receivePurchaseOrder(ReceivePosPurchaseOrderRequest $request, Property $property, int $purchaseOrder, ReceivePosPurchaseOrder $receivePosPurchaseOrder): RedirectResponse
    {
        $model = PosPurchaseOrder::query()->where('property_id', $property->id)->findOrFail($purchaseOrder);
        $overrides = [];

        foreach ((array) $request->validated('lines', []) as $row) {
            $overrides[(int) $row['line_id']] = [
                'quantity_received' => (string) $row['quantity_received'],
                'unit_cost' => isset($row['unit_cost']) ? (string) $row['unit_cost'] : null,
            ];
        }

        $this->toast($receivePosPurchaseOrder($request->user(), $property, $model, $overrides)->refusal, __('Purchase order received into stock.'));

        return back();
    }

    public function cancelPurchaseOrder(Request $request, Property $property, int $purchaseOrder, CancelPosPurchaseOrder $cancelPosPurchaseOrder): RedirectResponse
    {
        $model = PosPurchaseOrder::query()->where('property_id', $property->id)->findOrFail($purchaseOrder);
        $this->toast($cancelPosPurchaseOrder($request->user(), $property, $model)->refusal, __('Purchase order cancelled.'));

        return back();
    }

    private function saveIngredient(SavePosIngredientRequest $request, Property $property, SavePosIngredient $savePosIngredient, ?PosIngredient $ingredient): PosActionResult
    {
        return $savePosIngredient(
            $request->user(),
            $property,
            (string) $request->validated('name'),
            (string) $request->validated('base_unit'),
            $request->validated('purchase_unit'),
            (string) ($request->validated('purchase_to_base_ratio') ?? '1'),
            $request->validated('sku'),
            $request->validated('low_stock_threshold'),
            $request->boolean('active', true),
            $ingredient,
        );
    }
}
