<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Holidays and local events that move demand. Platform admins keep the shared calendars, without a property; a
 * property keeps its own.
 * See docs/08-rates/05-market-calendar.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('market_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('source', 40)->nullable()->unique();
            $table->boolean('reminds_hotels')->default(false);
            $table->boolean('shown_at_first')->default(true);
            $table->boolean('takes_property_dates')->default(false);
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['property_id', 'name']);
        });

        DB::statement('CREATE UNIQUE INDEX market_calendars_shared_name_unique ON market_calendars (name) WHERE property_id IS NULL');
        DB::statement('ALTER TABLE market_calendars ADD CONSTRAINT market_calendars_source_shared_check CHECK (source IS NULL OR property_id IS NULL)');

        Schema::create('market_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_calendar_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->nullable()->index()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('city', 100)->nullable();
            $table->boolean('may_change')->default(false);
            $table->unsignedSmallInteger('source_year')->nullable();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        DB::statement('ALTER TABLE market_dates ADD CONSTRAINT market_dates_order_check CHECK (ends_on >= starts_on)');

        Schema::create('market_date_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_date_id')->constrained()->cascadeOnDelete();
            $table->string('state', 40);

            $table->unique(['market_date_id', 'state']);
        });

        Schema::create('market_date_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('market_date_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('days_before');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['market_date_id', 'property_id', 'days_before']);
        });

        Schema::create('market_calendar_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('market_calendar_id')->constrained()->cascadeOnDelete();
            $table->boolean('shown');
            $table->timestamps();

            $table->unique(['property_id', 'market_calendar_id']);
        });

        $now = now();

        DB::table('market_calendars')->insert(array_map(
            fn (array $calendar): array => ['shown_at_first' => true, 'takes_property_dates' => false, ...$calendar, 'created_at' => $now, 'updated_at' => $now],
            [
                ['name' => 'Malaysia public holidays', 'source' => 'malaysia_public_holidays', 'reminds_hotels' => false],
                ['name' => 'Malaysia school holidays', 'source' => 'malaysia_school_holidays', 'reminds_hotels' => false],
                ['name' => 'China holidays', 'source' => null, 'reminds_hotels' => false, 'shown_at_first' => false],
                ['name' => 'UK holidays', 'source' => null, 'reminds_hotels' => false, 'shown_at_first' => false],
                ['name' => 'Local events', 'source' => null, 'reminds_hotels' => true, 'takes_property_dates' => true],
            ],
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('market_calendar_choices');
        Schema::dropIfExists('market_date_reminders');
        Schema::dropIfExists('market_date_states');
        Schema::dropIfExists('market_dates');
        Schema::dropIfExists('market_calendars');
    }
};
