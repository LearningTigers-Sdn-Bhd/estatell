<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the property calls its booking summary. The default keeps today's title for every property.
     */
    public function up(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->string('title')->default('booking_summary');
        });

        DB::statement("ALTER TABLE booking_summary_settings ADD CONSTRAINT booking_summary_settings_title_check CHECK (title IN ('booking_summary', 'proforma_invoice', 'reservation_summary'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE booking_summary_settings DROP CONSTRAINT booking_summary_settings_title_check');

        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->dropColumn('title');
        });
    }
};
