<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations. See docs/36-unit-owners/02-data-model.md.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_unit_owner')->default(false)->after('is_company_user');
        });

        DB::statement('ALTER TABLE users DROP CONSTRAINT users_one_kind_check');
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_one_kind_check CHECK (num_nonnulls(property_id, partner_id) + is_admin::int + is_company_user::int + is_unit_owner::int = 1)');

        Schema::table('property_settings', function (Blueprint $table) {
            $table->boolean('unit_owner_show_amounts')->default(false);
        });

        Schema::create('unit_owners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('phone', 40)->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE unit_owners ADD CONSTRAINT unit_owners_name_check CHECK (name = btrim(name) AND name <> '')");
        DB::statement('CREATE UNIQUE INDEX unit_owners_active_name_unique ON unit_owners (property_id, lower(name)) WHERE archived_at IS NULL');

        Schema::create('unit_owner_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_owner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_status_check CHECK (status IN ('pending', 'active', 'revoked'))");
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_active_accepted_check CHECK (status <> 'active' OR accepted_at IS NOT NULL)");
        DB::statement("ALTER TABLE unit_owner_users ADD CONSTRAINT unit_owner_users_revoked_check CHECK (status <> 'revoked' OR revoked_at IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX unit_owner_users_open_owner_unique ON unit_owner_users (unit_owner_id) WHERE status IN ('pending', 'active')");
        DB::statement("CREATE UNIQUE INDEX unit_owner_users_open_user_unique ON unit_owner_users (property_id, user_id) WHERE status IN ('pending', 'active')");
        DB::statement('CREATE INDEX unit_owner_users_user_id_index ON unit_owner_users (user_id)');

        Schema::create('room_owner_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('unit_owner_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->timestamps();

            $table->index(['property_id', 'unit_owner_id']);
            $table->index(['property_id', 'room_id']);
        });

        DB::statement('ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        DB::statement("ALTER TABLE room_owner_contracts ADD CONSTRAINT room_owner_contracts_no_overlap EXCLUDE USING gist (room_id WITH =, daterange(starts_on, ends_on, '[]') WITH &&)");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('room_owner_contracts');
        Schema::dropIfExists('unit_owner_users');
        Schema::dropIfExists('unit_owners');

        Schema::table('property_settings', function (Blueprint $table) {
            $table->dropColumn('unit_owner_show_amounts');
        });

        DB::table('users')->where('is_unit_owner', true)->delete();
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_one_kind_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_unit_owner');
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_one_kind_check CHECK (num_nonnulls(property_id, partner_id) + is_admin::int + is_company_user::int = 1)');
    }
};
