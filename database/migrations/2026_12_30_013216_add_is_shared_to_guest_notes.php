<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A note that staff share with the linked guests at the other properties. Notes written before stay private.
     * See docs/11-guests/06-shared-profiles.md#shared-notes.
     */
    public function up(): void
    {
        Schema::table('guest_notes', function (Blueprint $table) {
            $table->boolean('is_shared')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('guest_notes', function (Blueprint $table) {
            $table->dropColumn('is_shared');
        });
    }
};
