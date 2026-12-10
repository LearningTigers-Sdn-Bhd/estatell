<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Who a property's guest emails come from, its reminder switches and its last owner warning. One row per property;
     * no row means every default. See docs/38-guest-emails/06-sending.md#sender.
     */
    public function up(): void
    {
        Schema::create('property_email_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('sender_name', 70)->nullable();
            $table->text('reply_to')->nullable();
            $table->boolean('payment_reminder_enabled')->default(true);
            $table->boolean('pre_arrival_enabled')->default(true);
            $table->timestamp('warned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_email_settings');
    }
};
