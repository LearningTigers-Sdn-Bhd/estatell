<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table): void {
            $table->boolean('qr_auto_accept')->default(false)->after('qr_ignore_stock');
            $table->string('ods_token', 32)->nullable()->unique()->after('cfd_duitnow_qr_path');
        });
    }

    public function down(): void
    {
        Schema::table('pos_outlets', function (Blueprint $table): void {
            $table->dropUnique(['ods_token']);
            $table->dropColumn(['qr_auto_accept', 'ods_token']);
        });
    }
};
