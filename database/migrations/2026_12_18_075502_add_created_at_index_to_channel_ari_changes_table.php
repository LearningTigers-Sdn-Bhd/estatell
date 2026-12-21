<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Activity page filters the updates by the day they were made. See docs/21-channels/08-channel-manager-pages.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('channel_ari_changes', function (Blueprint $table) {
            $table->index(['channel_property_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('channel_ari_changes', function (Blueprint $table) {
            $table->dropIndex(['channel_property_id', 'created_at']);
            $table->dropIndex(['created_at']);
        });
    }
};
