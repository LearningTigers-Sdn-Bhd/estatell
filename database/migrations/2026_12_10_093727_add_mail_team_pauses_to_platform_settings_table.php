<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When MillionSend paused each team, from its `deliverability.paused` webhook. An admin clears it once the team is
     * reinstated. See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
     */
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->timestamp('app_mail_paused_at')->nullable();
            $table->timestamp('guest_mail_paused_at')->nullable();
        });

        Cache::forget('platform_settings');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('platform_settings', function (Blueprint $table) {
            $table->dropColumn(['app_mail_paused_at', 'guest_mail_paused_at']);
        });

        Cache::forget('platform_settings');
    }
};
