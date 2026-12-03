<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two more switches on a booking's letter. Both start on, so saved letters print as before.
     * See docs/12-reservations/17-confirmation-letter.md#data-model.
     */
    public function up(): void
    {
        Schema::table('reservation_confirmation_letters', function (Blueprint $table) {
            $table->boolean('show_recipient')->default(true);
            $table->boolean('show_cancellation_policy')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservation_confirmation_letters', function (Blueprint $table) {
            $table->dropColumn(['show_recipient', 'show_cancellation_policy']);
        });
    }
};
