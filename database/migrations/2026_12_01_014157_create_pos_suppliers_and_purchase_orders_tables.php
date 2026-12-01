<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('contact_name', 120)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('phone', 40)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        DB::statement('create unique index pos_suppliers_property_name_unique on pos_suppliers (property_id, lower(name))');

        Schema::create('pos_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->restrictOnDelete();
            $table->foreignId('pos_supplier_id')->constrained('pos_suppliers')->restrictOnDelete();
            $table->string('po_number', 40);
            $table->string('status', 24)->default('draft');
            $table->date('expected_date')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'po_number']);
            $table->index(['property_id', 'pos_outlet_id', 'status']);
        });

        Schema::create('pos_purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_purchase_order_id')->constrained('pos_purchase_orders')->cascadeOnDelete();
            $table->foreignId('pos_ingredient_id')->constrained('pos_ingredients')->restrictOnDelete();
            $table->decimal('quantity_ordered', 12, 4);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('quantity_received', 12, 4)->default(0);
            $table->timestamps();

            $table->unique(['pos_purchase_order_id', 'pos_ingredient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_purchase_order_lines');
        Schema::dropIfExists('pos_purchase_orders');
        Schema::dropIfExists('pos_suppliers');
    }
};
