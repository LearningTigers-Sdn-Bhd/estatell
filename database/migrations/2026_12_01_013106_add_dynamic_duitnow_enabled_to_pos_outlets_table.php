<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->boolean('dynamic_duitnow_enabled')->default(false)->after('qr_auto_accept');
        });
    }

    public function down(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table) {
            $table->dropColumn('dynamic_duitnow_enabled');
        });
    }
};
