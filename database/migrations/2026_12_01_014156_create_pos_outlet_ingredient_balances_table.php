<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_outlet_ingredient_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->cascadeOnDelete();
            $table->foreignId('pos_ingredient_id')->constrained('pos_ingredients')->cascadeOnDelete();
            $table->decimal('balance', 12, 4)->default(0);
            $table->timestamp('updated_at')->useCurrent();

            $table->unique(['pos_outlet_id', 'pos_ingredient_id']);
            $table->index(['property_id', 'pos_ingredient_id']);
        });

        DB::statement('
            insert into pos_outlet_ingredient_balances (property_id, pos_outlet_id, pos_ingredient_id, balance, updated_at)
            select property_id, pos_outlet_id, pos_ingredient_id, coalesce(sum(quantity_delta), 0), now()
            from pos_stock_movements
            group by property_id, pos_outlet_id, pos_ingredient_id
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_outlet_ingredient_balances');
    }
};
