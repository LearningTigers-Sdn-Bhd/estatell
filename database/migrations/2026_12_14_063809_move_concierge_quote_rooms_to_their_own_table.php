<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A quote holds a list of rooms, so a party no single room fits can get a room set. Every existing quote becomes room 1,
 * with its quoted total as the room's line total, and its children move to that room. The rate plan stays on the quote:
 * one plan per set. See docs/35-ai-assistant/03-places-and-routes.md#room-sets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concierge_quote_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('concierge_quote_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->foreignId('room_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('adults');
            $table->decimal('line_total', 12, 2);

            $table->unique(['concierge_quote_id', 'position']);
        });

        DB::statement('ALTER TABLE concierge_quote_rooms ADD CONSTRAINT concierge_quote_rooms_position_check CHECK (position > 0)');
        DB::statement('ALTER TABLE concierge_quote_rooms ADD CONSTRAINT concierge_quote_rooms_adults_check CHECK (adults > 0)');

        DB::statement('INSERT INTO concierge_quote_rooms (concierge_quote_id, position, room_type_id, adults, line_total)
            SELECT id, 1, room_type_id, adults, quoted_total FROM concierge_quotes');

        Schema::table('concierge_quote_children', function (Blueprint $table) {
            $table->foreignId('concierge_quote_room_id')->nullable()->constrained()->cascadeOnDelete();
        });

        DB::statement('UPDATE concierge_quote_children SET concierge_quote_room_id = concierge_quote_rooms.id
            FROM concierge_quote_rooms
            WHERE concierge_quote_rooms.concierge_quote_id = concierge_quote_children.concierge_quote_id
            AND concierge_quote_rooms.position = 1');

        Schema::table('concierge_quote_children', function (Blueprint $table) {
            $table->foreignId('concierge_quote_room_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('concierge_quote_id');
            $table->index('concierge_quote_room_id');
        });

        DB::statement('ALTER TABLE concierge_quotes DROP CONSTRAINT concierge_quotes_adults_check');

        Schema::table('concierge_quotes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_type_id');
            $table->dropColumn('adults');
        });
    }

    /**
     * Safe while every quote has one room: room 1 moves back onto its quote.
     */
    public function down(): void
    {
        Schema::table('concierge_quotes', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('adults')->nullable();
        });

        DB::statement('UPDATE concierge_quotes SET room_type_id = concierge_quote_rooms.room_type_id, adults = concierge_quote_rooms.adults
            FROM concierge_quote_rooms
            WHERE concierge_quote_rooms.concierge_quote_id = concierge_quotes.id
            AND concierge_quote_rooms.position = 1');

        Schema::table('concierge_quotes', function (Blueprint $table) {
            $table->foreignId('room_type_id')->nullable(false)->change();
            $table->unsignedSmallInteger('adults')->nullable(false)->change();
        });

        DB::statement('ALTER TABLE concierge_quotes ADD CONSTRAINT concierge_quotes_adults_check CHECK (adults > 0)');

        Schema::table('concierge_quote_children', function (Blueprint $table) {
            $table->foreignId('concierge_quote_id')->nullable()->constrained()->cascadeOnDelete();
        });

        DB::statement('UPDATE concierge_quote_children SET concierge_quote_id = concierge_quote_rooms.concierge_quote_id
            FROM concierge_quote_rooms
            WHERE concierge_quote_rooms.id = concierge_quote_children.concierge_quote_room_id');

        Schema::table('concierge_quote_children', function (Blueprint $table) {
            $table->foreignId('concierge_quote_id')->nullable(false)->change();
            $table->dropConstrainedForeignId('concierge_quote_room_id');
            $table->index('concierge_quote_id');
        });

        Schema::dropIfExists('concierge_quote_rooms');
    }
};
