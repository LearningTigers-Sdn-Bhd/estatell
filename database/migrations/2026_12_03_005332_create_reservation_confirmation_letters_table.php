<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Staff edits to one booking's confirmation letter, one row per language. A row exists only after the first edit.
     * See docs/12-reservations/17-confirmation-letter.md#data-model.
     */
    public function up(): void
    {
        Schema::create('reservation_confirmation_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_id')->constrained()->cascadeOnDelete();
            $table->string('locale', 5);
            $table->foreignId('terms_document_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->boolean('show_prices')->default(true);
            $table->boolean('show_payment_details')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['reservation_id', 'locale']);
        });

        DB::statement("ALTER TABLE reservation_confirmation_letters ADD CONSTRAINT reservation_confirmation_letters_locale_check CHECK (locale IN ('en', 'ms'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_confirmation_letters');
    }
};
