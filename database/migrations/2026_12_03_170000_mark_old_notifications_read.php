<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Mark every notification saved before the bell shipped as read, so the bell starts at 0 and counts only what comes
     * after the deploy. The old rows stay in the All tab. See docs/04-notifications/05-in-app-notifications.md#data-model.
     */
    public function up(): void
    {
        DB::table('notifications')->whereNull('read_at')->update(['read_at' => now()]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The rows marked here cannot be told apart from rows a user read, so they stay read.
    }
};
