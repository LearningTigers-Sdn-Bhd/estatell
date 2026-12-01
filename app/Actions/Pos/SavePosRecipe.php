<?php

namespace App\Actions\Pos;

use App\Models\PosIngredient;
use App\Models\PosItemVariant;
use App\Models\PosModifierOption;
use App\Models\PosRecipe;
use App\Models\Property;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Replace the recipe of one item variant or modifier option: the ingredients it uses and how much of each, in the
 * ingredient's base unit. An empty list removes the recipe. Each ingredient must belong to the property and each
 * quantity be more than zero (`recipe_ingredient_invalid`, `recipe_quantity_invalid`). A refusal writes nothing.
 * See docs/34-native-pos/07-inventory-and-recipes.md.
 */
class SavePosRecipe
{
    /**
     * @param  array<int|string, string|int|float>  $quantities  Ingredient id to quantity in its base unit.
     */
    public function __invoke(User $actor, Property $property, PosItemVariant|PosModifierOption $target, array $quantities): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $target, $quantities): PosActionResult {
            if ($target->property_id !== $property->id) {
                return PosActionResult::refused('variant_invalid');
            }

            $ids = array_map(fn (int|string $id): int => (int) $id, array_keys($quantities));

            if (PosIngredient::query()->where('property_id', $property->id)->whereIn('id', $ids)->count() !== count($ids)) {
                return PosActionResult::refused('recipe_ingredient_invalid');
            }

            foreach ($quantities as $quantity) {
                if (! is_numeric($quantity) || BigDecimal::of((string) $quantity)->isLessThanOrEqualTo(0)) {
                    return PosActionResult::refused('recipe_quantity_invalid');
                }
            }

            $target->recipes()->delete();

            foreach ($quantities as $ingredientId => $quantity) {
                PosRecipe::query()->create([
                    'property_id' => $property->id,
                    'pos_item_variant_id' => $target instanceof PosItemVariant ? $target->id : null,
                    'pos_modifier_option_id' => $target instanceof PosModifierOption ? $target->id : null,
                    'pos_ingredient_id' => (int) $ingredientId,
                    'quantity_in_base_unit' => (string) $quantity,
                ]);
            }

            activity()->performedOn($target)->causedBy($actor)->event('pos.recipe_saved')
                ->withProperties([
                    'property_id' => $property->id,
                    'target_type' => $target instanceof PosModifierOption ? 'modifier_option' : 'variant',
                    'ingredients' => count($quantities),
                ])
                ->log('POS recipe saved');

            return PosActionResult::saved($target);
        });
    }
}
