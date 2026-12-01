<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_orders', function (Blueprint $table) {
            $table->string('e_invoice_note_number', 100)->nullable();
            $table->timestamp('e_invoice_note_recorded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pos_orders', function (Blueprint $table) {
            $table->dropColumn(['e_invoice_note_number', 'e_invoice_note_recorded_at']);
        });
    }
};
