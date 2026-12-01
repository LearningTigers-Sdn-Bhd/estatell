<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Online payments saved as paid that no bill used, from before `unapplied` existed, so Finance lists them. */
    public function up(): void
    {
        DB::table('pos_online_payments')
            ->where('status', 'paid')
            ->whereNotExists(fn ($query) => $query->from('pos_order_payments')
                ->whereColumn('pos_order_payments.pos_order_id', 'pos_online_payments.pos_order_id')
                ->whereColumn('pos_order_payments.reference', 'pos_online_payments.gateway_payment_id'))
            ->update(['status' => 'unapplied', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The old status could not tell these apart, so there is nothing to restore.
    }
};
