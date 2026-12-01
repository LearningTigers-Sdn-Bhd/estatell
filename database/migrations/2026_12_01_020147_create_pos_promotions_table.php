<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_outlet_id')->nullable()->constrained('pos_outlets')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('kind', 24);
            $table->string('code', 40)->nullable();
            $table->string('discount_type', 24);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('min_spend', 12, 2)->nullable();
            $table->unsignedSmallInteger('buy_quantity')->nullable();
            $table->unsignedSmallInteger('get_quantity')->nullable();
            $table->string('target_type', 16)->default('all');
            $table->jsonb('target_ids')->nullable();
            $table->jsonb('days_of_week')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->integer('priority')->default(10);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['property_id', 'active', 'kind']);
        });

        DB::statement('create unique index pos_promotions_property_code_unique on pos_promotions (property_id, lower(code)) where code is not null');

        Schema::table('pos_order_discounts', function (Blueprint $table) {
            $table->foreignId('pos_promotion_id')->nullable()->after('discount_id')->constrained('pos_promotions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pos_order_discounts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pos_promotion_id');
        });

        Schema::dropIfExists('pos_promotions');
    }
};
