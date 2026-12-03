<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The WhatsApp number of a chat API thread, encrypted. The 90-day text purge clears it with the guest name.
 * See docs/35-ai-assistant/03-places-and-routes.md#threads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_threads', function (Blueprint $table) {
            $table->text('guest_phone')->nullable()->after('guest_name');
        });
    }

    public function down(): void
    {
        Schema::table('ai_threads', function (Blueprint $table) {
            $table->dropColumn('guest_phone');
        });
    }
};
