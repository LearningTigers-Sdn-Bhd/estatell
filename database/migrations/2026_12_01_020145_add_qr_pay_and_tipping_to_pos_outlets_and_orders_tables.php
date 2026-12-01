<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->boolean('qr_online_payment_enabled')->default(false)->after('dynamic_duitnow_enabled');
            $table->boolean('tipping_enabled')->default(false)->after('qr_online_payment_enabled');
            $table->jsonb('tip_presets')->nullable()->after('tipping_enabled');
        });

        Schema::table('pos_orders', function (Blueprint $table) {
            $table->decimal('tip_amount', 12, 2)->default(0)->after('grand_total');
            $table->string('promo_code', 40)->nullable()->after('order_note');
        });

        Schema::table('pos_order_payments', function (Blueprint $table) {
            $table->decimal('tip_amount', 12, 2)->default(0)->after('amount');
        });

        Schema::table('pos_order_discounts', function (Blueprint $table) {
            $table->foreignId('applied_by_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('pos_order_discounts', function (Blueprint $table) {
            $table->foreignId('applied_by_user_id')->nullable(false)->change();
        });

        Schema::table('pos_order_payments', function (Blueprint $table) {
            $table->dropColumn('tip_amount');
        });

        Schema::table('pos_orders', function (Blueprint $table) {
            $table->dropColumn(['tip_amount', 'promo_code']);
        });

        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->dropColumn(['qr_online_payment_enabled', 'tipping_enabled', 'tip_presets']);
        });
    }
};
