<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bank accounts can be soft deleted. A deleted account frees its number, so the unique index covers only accounts
     * that are not deleted. See docs/soft-delete.md.
     */
    public function up(): void
    {
        Schema::table('property_bank_accounts', function (Blueprint $table) {
            $table->softDeletes();
            $table->dropUnique(['property_id', 'account_number']);
        });

        DB::statement('CREATE UNIQUE INDEX property_bank_accounts_property_id_account_number_unique ON property_bank_accounts (property_id, account_number) WHERE deleted_at IS NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX property_bank_accounts_property_id_account_number_unique');

        Schema::table('property_bank_accounts', function (Blueprint $table) {
            $table->unique(['property_id', 'account_number']);
            $table->dropSoftDeletes();
        });
    }
};
