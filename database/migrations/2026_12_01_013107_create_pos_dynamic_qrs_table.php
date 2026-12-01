<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_dynamic_qrs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pos_outlet_id')->constrained('pos_outlets')->restrictOnDelete();
            $table->foreignId('pos_order_id')->constrained('pos_orders')->restrictOnDelete();
            $table->foreignId('pos_register_id')->nullable()->constrained('pos_registers')->nullOnDelete();
            $table->string('payment_mode', 16)->default('live');
            $table->string('provider', 32)->default('curlec');
            $table->string('provider_qr_id', 100)->unique();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 3)->default('MYR');
            $table->text('qr_payload')->nullable();
            $table->text('qr_image_url')->nullable();
            $table->string('status', 24)->default('pending');
            $table->string('gateway_payment_id', 100)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->jsonb('raw_response')->nullable();
            $table->timestamps();

            $table->index(['pos_order_id', 'status']);
            $table->index(['property_id', 'pos_outlet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_dynamic_qrs');
    }
};
