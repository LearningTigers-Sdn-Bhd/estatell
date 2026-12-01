<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The code and name a transaction code had from each business date on. One row per code per date; several changes
     * on one date keep the last. A code that never changed has no rows. See docs/06-catalogues/08-code-rename.md#code-history.
     */
    public function up(): void
    {
        Schema::create('transaction_code_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_code_id')->constrained()->restrictOnDelete();
            $table->string('code', 50);
            $table->string('name', 100);
            $table->date('effective_from');
            $table->foreignId('changed_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['transaction_code_id', 'effective_from']);
            $table->index('property_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_code_versions');
    }
};
