<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A room type can print its own confirmation letter, else the property default. The next
     * migration seeds the letters, once the tables the seeder needs exist.
     */
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->foreignId('letter_document_id')->nullable()->constrained('terms_documents')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('letter_document_id');
        });
    }
};
