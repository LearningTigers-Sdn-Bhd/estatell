<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE owner_payments DROP CONSTRAINT owner_payments_status_check');
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_status_check CHECK (status IN ('pending', 'processing', 'partial', 'reported', 'paid', 'on_hold', 'failed'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE owner_payments SET status = 'pending' WHERE status = 'reported'");
        DB::statement('ALTER TABLE owner_payments DROP CONSTRAINT owner_payments_status_check');
        DB::statement("ALTER TABLE owner_payments ADD CONSTRAINT owner_payments_status_check CHECK (status IN ('pending', 'processing', 'partial', 'paid', 'on_hold', 'failed'))");
    }
};
