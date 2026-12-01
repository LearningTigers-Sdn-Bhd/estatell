<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_online_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->restrictOnDelete();
            $table->foreignId('pos_order_id')->constrained('pos_orders')->restrictOnDelete();
            $table->foreignId('pos_qr_session_id')->nullable()->constrained('pos_qr_sessions')->nullOnDelete();
            $table->string('payment_mode', 16)->default('live');
            $table->string('provider', 32)->default('curlec');
            $table->string('gateway_order_id', 100)->unique();
            $table->string('gateway_payment_id', 100)->nullable();
            $table->decimal('amount', 12, 2);
            $table->decimal('tip_amount', 12, 2)->default(0);
            $table->string('currency', 3)->default('MYR');
            $table->string('status', 24)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->jsonb('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['pos_order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_online_payments');
    }
};
