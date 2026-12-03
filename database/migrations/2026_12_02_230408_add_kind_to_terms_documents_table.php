<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Terms documents also hold confirmation letters. Existing documents are registration terms, and each kind
     * has its own default.
     */
    public function up(): void
    {
        Schema::table('terms_documents', function (Blueprint $table) {
            $table->string('kind')->default('registration_terms');
        });

        DB::statement("ALTER TABLE terms_documents ADD CONSTRAINT terms_documents_kind_check CHECK (kind IN ('registration_terms', 'confirmation_letter'))");
        DB::statement('DROP INDEX terms_documents_one_default_per_property');
        DB::statement('CREATE UNIQUE INDEX terms_documents_one_default_per_kind ON terms_documents (property_id, kind) WHERE is_default');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX terms_documents_one_default_per_kind');
        DB::statement('CREATE UNIQUE INDEX terms_documents_one_default_per_property ON terms_documents (property_id) WHERE is_default');
        DB::statement('ALTER TABLE terms_documents DROP CONSTRAINT terms_documents_kind_check');

        Schema::table('terms_documents', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
