<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The part of each property in an AR payment matched to the invoice of an agent trip. An allocation with no rows belongs to
 * the property of its payment. See docs/15-city-ledger/03-ar-payments.md.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ar_allocation_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ar_allocation_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamps();

            $table->unique(['ar_allocation_id', 'property_id']);
            $table->index('property_id');
        });

        DB::statement('ALTER TABLE ar_allocation_shares ADD CONSTRAINT ar_allocation_shares_amount_check CHECK (amount > 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ar_allocation_shares');
    }
};
