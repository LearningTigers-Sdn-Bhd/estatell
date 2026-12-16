<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The runs of AI test cases. Only the latest result of each case is kept. See
     * docs/35-ai-assistant/08-ai-templates-admin.md#data-model.
     */
    public function up(): void
    {
        Schema::create('ai_test_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_version_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->unsignedBigInteger('cost_micros')->default(0);
            $table->foreignId('started_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'updated_at']);
        });

        Schema::create('ai_test_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_test_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_test_case_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 20);
            $table->smallInteger('runs_passed')->default(0);
            $table->smallInteger('runs_total')->default(0);
            $table->text('reason')->nullable();

            $table->index(['ai_test_run_id', 'status']);
        });

        Schema::create('ai_test_result_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_test_result_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('attempt');
            $table->unsignedInteger('position');
            $table->string('kind', 20);
            $table->text('text');
            $table->boolean('passed')->nullable();

            $table->unique(['ai_test_result_id', 'attempt', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_test_result_lines');
        Schema::dropIfExists('ai_test_results');
        Schema::dropIfExists('ai_test_runs');
    }
};
