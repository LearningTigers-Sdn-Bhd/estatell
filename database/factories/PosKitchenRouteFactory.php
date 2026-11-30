<?php

namespace Database\Factories;

use App\Models\PosCategory;
use App\Models\PosKitchenRoute;
use App\Models\PosKitchenStation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PosKitchenRoute>
 */
class PosKitchenRouteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kitchen_station_id' => PosKitchenStation::factory(),
            'property_id' => fn (array $attributes): int => PosKitchenStation::query()->whereKey($attributes['kitchen_station_id'])->sole()->property_id,
            'pos_outlet_id' => fn (array $attributes): int => PosKitchenStation::query()->whereKey($attributes['kitchen_station_id'])->sole()->pos_outlet_id,
            'pos_category_id' => fn (array $attributes): int => PosCategory::factory()->create(['property_id' => $attributes['property_id']])->id,
            'pos_item_id' => null,
        ];
    }
}
