<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('category');
            $table->decimal('amount', 12, 2);
            $table->string('recurrence');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('scope');
            $table->string('allocation');
            $table->string('notes', 300)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['property_id', 'starts_on']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE property_costs
                ADD CONSTRAINT property_costs_amount_check CHECK (amount > 0),
                ADD CONSTRAINT property_costs_name_check CHECK (name = btrim(name) AND name <> ''),
                ADD CONSTRAINT property_costs_dates_check CHECK (ends_on IS NULL OR (recurrence = 'monthly' AND ends_on >= starts_on))
            SQL);

        Schema::create('property_cost_rooms', function (Blueprint $table): void {
            $table->foreignId('property_cost_id')->constrained()->cascadeOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->primary(['property_cost_id', 'room_id']);
        });

        Schema::create('owner_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_owner_id')->constrained()->restrictOnDelete();
            $table->date('month');
            $table->smallInteger('revision');
            $table->string('status');
            $table->string('revenue_base');
            $table->decimal('total_revenue', 12, 2);
            $table->decimal('total_costs', 12, 2);
            $table->decimal('total_net', 12, 2);
            $table->decimal('owner_amount', 12, 2);
            $table->decimal('operator_amount', 12, 2);
            $table->char('currency', 3);
            $table->jsonb('snapshot');
            $table->timestamp('issued_at');
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->unique(['property_id', 'unit_owner_id', 'month', 'revision'], 'owner_statements_month_revision_unique');
            $table->index(['property_id', 'month']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE owner_statements
                ADD CONSTRAINT owner_statements_month_check CHECK (month = date_trunc('month', month)::date),
                ADD CONSTRAINT owner_statements_status_check CHECK (status IN ('issued', 'superseded')),
                ADD CONSTRAINT owner_statements_superseded_at_check CHECK ((status = 'superseded') = (superseded_at IS NOT NULL))
            SQL);

        DB::statement("CREATE UNIQUE INDEX owner_statements_issued_month_unique ON owner_statements (property_id, unit_owner_id, month) WHERE status = 'issued'");
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_statements');
        Schema::dropIfExists('property_cost_rooms');
        Schema::dropIfExists('property_costs');
    }
};
