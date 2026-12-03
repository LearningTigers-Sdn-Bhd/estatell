<?php

use App\Actions\Staff\SyncPermissions;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(SyncPermissions::class)();
    }

    /**
     * Keep permissions and grants that staff may already rely on.
     */
    public function down(): void {}
};
