<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * New properties call their booking summary "Proforma invoice"; existing properties keep their title. The
     * confirmation letter is new to everyone, so a property still on its old default moves to "Confirmation letter".
     */
    public function up(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->string('title')->default('proforma_invoice')->change();
        });

        Schema::table('confirmation_letter_settings', function (Blueprint $table) {
            $table->string('title')->default('confirmation_letter')->change();
        });

        DB::table('confirmation_letter_settings')->where('title', 'booking_confirmation')->update(['title' => 'confirmation_letter']);
    }

    /**
     * Reverse the migrations. The titles stay: the old defaults are only for new properties.
     */
    public function down(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->string('title')->default('booking_summary')->change();
        });

        Schema::table('confirmation_letter_settings', function (Blueprint $table) {
            $table->string('title')->default('booking_confirmation')->change();
        });
    }
};
