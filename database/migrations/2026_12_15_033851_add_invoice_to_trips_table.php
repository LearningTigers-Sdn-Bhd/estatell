<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One invoice for a whole trip. `invoice_number` comes from the trip lodge's Invoice series and stays on the trip when
 * the invoice is reopened, so issuing it again uses the same number (as a folio keeps its number). `invoiced_at` is set
 * while the invoice is issued. `ar_invoice_id` is the one City ledger invoice of an agent trip. See
 * docs/09-packages/04-cross-property-packages.md#trip-invoice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->string('invoice_number', 40)->nullable()->after('lead_reservation_id');
            $table->timestamp('invoiced_at')->nullable()->after('invoice_number');
            $table->foreignId('invoiced_by')->nullable()->after('invoiced_at')->constrained('users')->nullOnDelete();
            $table->foreignId('ar_invoice_id')->nullable()->after('invoiced_by')->constrained('ar_invoices')->restrictOnDelete();

            $table->unique(['property_id', 'invoice_number']);
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropUnique(['property_id', 'invoice_number']);
            $table->dropConstrainedForeignId('ar_invoice_id');
            $table->dropConstrainedForeignId('invoiced_by');
            $table->dropColumn(['invoice_number', 'invoiced_at']);
        });
    }
};
