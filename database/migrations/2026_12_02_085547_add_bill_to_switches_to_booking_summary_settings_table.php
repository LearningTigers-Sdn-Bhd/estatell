<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What prints under Bill to on the booking summary: the payer's address and the company's tax numbers. Both start
     * on, for existing properties too: a booker's address and tax numbers are what most payers ask for.
     */
    public function up(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->boolean('show_bill_to_address')->default(true);
            $table->boolean('show_company_tax_numbers')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('booking_summary_settings', function (Blueprint $table) {
            $table->dropColumn(['show_bill_to_address', 'show_company_tax_numbers']);
        });
    }
};
