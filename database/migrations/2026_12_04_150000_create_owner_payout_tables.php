<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_owner_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_owner_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('bank_name', 120);
            $table->string('account_name', 120);
            $table->text('account_number'); // encrypted by CipherSweet, so no length limit here
            $table->string('swift_code', 11)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('owner_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_owner_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->string('status');
            $table->decimal('amount', 12, 2)->nullable();
            $table->date('paid_on')->nullable();
            $table->string('method')->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('note', 500)->nullable();
            $table->jsonb('bank_snapshot')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['property_id', 'unit_owner_id', 'month']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE owner_payments
                ADD CONSTRAINT owner_payments_month_check CHECK (month = date_trunc('month', month)::date),
                ADD CONSTRAINT owner_payments_status_check CHECK (status IN ('pending', 'processing', 'partial', 'paid', 'on_hold', 'failed')),
                ADD CONSTRAINT owner_payments_amount_check CHECK (amount IS NULL OR amount >= 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_payments');
        Schema::dropIfExists('unit_owner_bank_accounts');
    }
};
