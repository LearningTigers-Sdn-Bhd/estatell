<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * An admin may set a prefix of two characters. Prefixes built from the name keep at least three.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE properties DROP CONSTRAINT properties_document_prefix_check');
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_document_prefix_check CHECK (document_prefix IS NULL OR document_prefix ~ '^[A-Z0-9]{2,6}$')");
    }

    /**
     * Fails while a property still has a prefix of two characters.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE properties DROP CONSTRAINT properties_document_prefix_check');
        DB::statement("ALTER TABLE properties ADD CONSTRAINT properties_document_prefix_check CHECK (document_prefix IS NULL OR document_prefix ~ '^[A-Z0-9]{3,6}$')");
    }
};
