<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The extra beds and mattresses a property owns, by type and count, and the ones assigned to rooms. A nightly
     * charge of an assigned bed is an add-on row that names it. See docs/39-extra-beds/01-overview.md.
     */
    public function up(): void
    {
        Schema::create('extra_beds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->unsignedInteger('quantity');
            $table->foreignId('charge_item_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('property_id');
        });

        Schema::create('unit_extra_beds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('extra_bed_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_guest_id')->nullable()->constrained()->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->decimal('unit_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->index('reservation_unit_id');
            $table->index(['extra_bed_id', 'starts_on', 'ends_on']);
            $table->index('unit_guest_id');
        });

        DB::statement('ALTER TABLE unit_extra_beds ADD CONSTRAINT unit_extra_beds_dates_check CHECK (ends_on > starts_on)');
        DB::statement('ALTER TABLE unit_extra_beds ADD CONSTRAINT unit_extra_beds_amount_check CHECK (unit_amount >= 0)');

        Schema::table('unit_add_ons', function (Blueprint $table) {
            $table->foreignId('unit_extra_bed_id')->nullable()->constrained()->nullOnDelete();
            $table->index('unit_extra_bed_id');
        });
    }

    public function down(): void
    {
        Schema::table('unit_add_ons', fn (Blueprint $table) => $table->dropConstrainedForeignId('unit_extra_bed_id'));
        Schema::dropIfExists('unit_extra_beds');
        Schema::dropIfExists('extra_beds');
    }
};
