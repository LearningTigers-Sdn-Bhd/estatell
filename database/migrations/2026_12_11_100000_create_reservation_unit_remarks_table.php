<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes and typed remarks of one unit (room or bed), next to those of its whole booking: a group's rooms each have
 * their own. One remark row per kind; an empty remark has no row. See docs/12-reservations/16-remarks.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservation_units', function (Blueprint $table) {
            $table->text('notes')->nullable();
        });

        Schema::create('reservation_unit_remarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reservation_unit_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('body', 500);
            $table->timestamps();

            $table->unique(['reservation_unit_id', 'kind']);
        });

        DB::statement("ALTER TABLE reservation_unit_remarks ADD CONSTRAINT reservation_unit_remarks_kind_check CHECK (kind IN ('housekeeping', 'dietary', 'package', 'payment'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('reservation_unit_remarks');

        Schema::table('reservation_units', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};
