<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The companies, sales people and market segments a saved view of the reservations list keeps.
     * See docs/12-reservations/18-list-views.md#phase-3-saved-views.
     */
    public function up(): void
    {
        Schema::create('reservation_view_companies', function (Blueprint $table) {
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->primary(['reservation_view_id', 'company_id']);
        });

        Schema::create('reservation_view_sales_people', function (Blueprint $table) {
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_person_id')->constrained('users')->cascadeOnDelete();

            $table->primary(['reservation_view_id', 'sales_person_id']);
        });

        Schema::create('reservation_view_market_segments', function (Blueprint $table) {
            $table->foreignId('reservation_view_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_segment_id')->constrained()->cascadeOnDelete();

            $table->primary(['reservation_view_id', 'market_segment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_view_market_segments');
        Schema::dropIfExists('reservation_view_sales_people');
        Schema::dropIfExists('reservation_view_companies');
    }
};
