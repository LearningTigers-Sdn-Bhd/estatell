<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One contact per property and chat API chat, grouping its threads. Existing threads get their contact from their hash.
 * Those contacts have no phone until the next message. See docs/35-ai-assistant/06-contacts.md.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('external_ref_hash', 64);
            $table->string('name', 100)->nullable();
            $table->text('phone')->nullable();
            $table->foreignId('guest_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();

            $table->unique(['property_id', 'external_ref_hash']);
            $table->index(['property_id', 'last_seen_at']);
        });

        Schema::table('ai_threads', function (Blueprint $table) {
            $table->foreignId('ai_contact_id')->nullable()->index()->constrained()->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            INSERT INTO ai_contacts (property_id, channel, external_ref_hash, name, first_seen_at, last_seen_at, created_at, updated_at)
            SELECT property_id,
                (array_agg(channel ORDER BY last_message_at DESC))[1],
                external_ref_hash,
                (array_agg(guest_name ORDER BY last_message_at DESC) FILTER (WHERE guest_name IS NOT NULL))[1],
                COALESCE(MIN(created_at), MIN(last_message_at)),
                MAX(last_message_at),
                CURRENT_TIMESTAMP,
                CURRENT_TIMESTAMP
            FROM ai_threads
            WHERE place = 'api' AND external_ref_hash IS NOT NULL AND channel IS NOT NULL
            GROUP BY property_id, external_ref_hash
            SQL);

        DB::statement(<<<'SQL'
            UPDATE ai_threads
            SET ai_contact_id = ai_contacts.id
            FROM ai_contacts
            WHERE ai_threads.place = 'api'
                AND ai_threads.property_id = ai_contacts.property_id
                AND ai_threads.external_ref_hash = ai_contacts.external_ref_hash
            SQL);
    }

    public function down(): void
    {
        Schema::table('ai_threads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_contact_id');
        });

        Schema::dropIfExists('ai_contacts');
    }
};
