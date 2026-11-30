<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kitchen routing per outlet. Categories and items are shared by every outlet of a property, so one station column on
     * them let one outlet's routing overwrite another's. Existing routing moves to the outlet of its station. The old
     * `kitchen_station_id` columns on categories and items are no longer read. See docs/34-native-pos/06-kitchen-kds-and-qr.md.
     */
    public function up(): void
    {
        Schema::create('pos_kitchen_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->restrictOnDelete();
            $table->foreignId('pos_category_id')->nullable()->constrained('pos_categories')->cascadeOnDelete();
            $table->foreignId('pos_item_id')->nullable()->constrained('pos_items')->cascadeOnDelete();
            $table->foreignId('kitchen_station_id')->constrained('pos_kitchen_stations')->cascadeOnDelete();
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX pos_kitchen_routes_category_unique ON pos_kitchen_routes (pos_outlet_id, pos_category_id) WHERE pos_category_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX pos_kitchen_routes_item_unique ON pos_kitchen_routes (pos_outlet_id, pos_item_id) WHERE pos_item_id IS NOT NULL');
        DB::statement('ALTER TABLE pos_kitchen_routes ADD CONSTRAINT pos_kitchen_routes_target_check CHECK ((pos_category_id IS NULL) <> (pos_item_id IS NULL))');

        foreach (['pos_categories' => 'pos_category_id', 'pos_items' => 'pos_item_id'] as $source => $column) {
            DB::statement("INSERT INTO pos_kitchen_routes (property_id, pos_outlet_id, {$column}, kitchen_station_id, created_at, updated_at) SELECT stations.property_id, stations.pos_outlet_id, targets.id, stations.id, now(), now() FROM {$source} AS targets JOIN pos_kitchen_stations AS stations ON stations.id = targets.kitchen_station_id");
        }

        DB::statement(<<<'SQL'
            WITH misrouted AS (
                SELECT lines.id, coalesce(item_route.kitchen_station_id, category_route.kitchen_station_id) AS station_id
                FROM pos_order_lines AS lines
                JOIN pos_orders AS orders ON orders.id = lines.pos_order_id
                JOIN pos_kitchen_stations AS station ON station.id = lines.kitchen_station_id
                LEFT JOIN business_dates AS trading_date ON trading_date.property_id = orders.property_id AND trading_date.status <> 'closed'
                LEFT JOIN pos_item_variants AS variants ON variants.id = lines.pos_item_variant_id
                LEFT JOIN pos_items AS items ON items.id = variants.pos_item_id AND NOT items.is_combo
                LEFT JOIN pos_kitchen_routes AS item_route ON item_route.pos_outlet_id = orders.pos_outlet_id AND item_route.pos_item_id = items.id
                LEFT JOIN pos_kitchen_routes AS category_route ON category_route.pos_outlet_id = orders.pos_outlet_id AND category_route.pos_category_id = items.pos_category_id
                WHERE station.pos_outlet_id <> orders.pos_outlet_id
                  AND lines.kitchen_status IN ('fired', 'preparing', 'ready')
                  AND (orders.status = 'open' OR (
                      orders.status = 'settled' AND orders.order_type = 'sale'
                      AND (orders.business_date >= trading_date.date OR orders.settled_at >= now() - interval '3 hours')
                  ))
            )
            UPDATE pos_order_lines AS lines
            SET kitchen_station_id = misrouted.station_id
            FROM misrouted
            WHERE lines.id = misrouted.id
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_kitchen_routes');
    }
};
