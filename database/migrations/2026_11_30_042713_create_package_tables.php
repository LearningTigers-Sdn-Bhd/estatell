<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cross-property packages. `rate_plan_package_legs` is a package's suggested itinerary: its own lodge, a partner lodge
     * of the same group (with the complimentary plan the partner books it on), or a third-party hotel. A booking makes one
     * reservation per estatell lodge, linked in `package_stays`, and one `package_external_legs` row per third-party
     * stay. See docs/09-packages/04-cross-property-packages.md.
     */
    public function up(): void
    {
        Schema::create('rate_plan_package_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rate_plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('leg_order');
            $table->foreignId('leg_property_id')->nullable()->constrained('properties')->restrictOnDelete();
            $table->foreignId('partner_rate_plan_id')->nullable()->constrained('rate_plans')->restrictOnDelete();
            $table->unsignedSmallInteger('default_nights');
            $table->string('third_party_name', 150)->nullable();
            $table->timestamps();

            $table->unique(['rate_plan_id', 'leg_order']);
        });

        DB::statement('ALTER TABLE rate_plan_package_legs ADD CONSTRAINT rate_plan_package_legs_nights_check CHECK (default_nights BETWEEN 1 AND 30)');
        DB::statement('ALTER TABLE rate_plan_package_legs ADD CONSTRAINT rate_plan_package_legs_kind_check CHECK ((leg_property_id IS NULL) = (third_party_name IS NOT NULL))');
        DB::statement('ALTER TABLE rate_plan_package_legs ADD CONSTRAINT rate_plan_package_legs_partner_plan_check CHECK ((partner_rate_plan_id IS NOT NULL) = (leg_property_id IS NOT NULL AND leg_property_id <> property_id))');

        Schema::create('package_stays', function (Blueprint $table) {
            $table->id();
            $table->uuid('package_group_id');
            $table->foreignId('selling_reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->foreignId('selling_property_id')->constrained('properties')->restrictOnDelete();
            $table->foreignId('reservation_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->string('role', 10);
            $table->unsignedSmallInteger('leg_order');
            $table->timestamps();

            $table->index('package_group_id');
            $table->index('selling_reservation_id');
        });

        DB::statement("ALTER TABLE package_stays ADD CONSTRAINT package_stays_role_check CHECK (role IN ('seller', 'partner'))");

        Schema::create('package_external_legs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('selling_reservation_id')->constrained('reservations')->cascadeOnDelete();
            $table->unsignedSmallInteger('leg_order');
            $table->string('hotel_name', 150);
            $table->date('arrival_date');
            $table->date('departure_date');
            $table->string('confirmation_number', 60)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index('selling_reservation_id');
        });

        DB::statement('ALTER TABLE package_external_legs ADD CONSTRAINT package_external_legs_dates_check CHECK (departure_date > arrival_date)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('package_external_legs');
        Schema::dropIfExists('package_stays');
        Schema::dropIfExists('rate_plan_package_legs');
    }
};
