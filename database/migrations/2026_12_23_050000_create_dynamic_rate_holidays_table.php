<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The change to the price of nights on a holiday or event, for a whole calendar or for one date. See
     * docs/08-rates/06-dynamic-rates.md.
     */
    public function up(): void
    {
        Schema::create('dynamic_rate_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dynamic_rate_setting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_calendar_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('market_date_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('percent', 5, 2);
            $table->timestamps();

            $table->unique(['dynamic_rate_setting_id', 'market_calendar_id']);
            $table->unique(['dynamic_rate_setting_id', 'market_date_id']);
            $table->index('market_calendar_id');
            $table->index('market_date_id');
        });

        DB::statement('ALTER TABLE dynamic_rate_holidays ADD CONSTRAINT dynamic_rate_holidays_target_check CHECK (num_nonnulls(market_calendar_id, market_date_id) = 1)');
        DB::statement('ALTER TABLE dynamic_rate_holidays ADD CONSTRAINT dynamic_rate_holidays_percent_check CHECK (percent > -100)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dynamic_rate_holidays');
    }
};
