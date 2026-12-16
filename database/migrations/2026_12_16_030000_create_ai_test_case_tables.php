<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The test cases of an AI template. See docs/35-ai-assistant/08-ai-templates-admin.md#data-model.
     */
    public function up(): void
    {
        Schema::create('ai_test_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('group_name');
            $table->string('name');
            $table->string('place', 40);
            $table->boolean('teen_age_group')->default(false);
            $table->smallInteger('max_quote_rooms')->nullable();
            $table->timestamps();

            $table->index(['ai_template_id', 'position']);
        });

        DB::statement('ALTER TABLE ai_test_cases ADD CONSTRAINT ai_test_cases_max_quote_rooms_check CHECK (max_quote_rooms BETWEEN 1 AND 10)');

        Schema::create('ai_test_case_turns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_test_case_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('message');
            $table->text('judge_rule')->nullable();

            $table->unique(['ai_test_case_id', 'position']);
        });

        Schema::create('ai_test_case_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_test_case_turn_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('tool', 40)->nullable();

            $table->index('ai_test_case_turn_id');
        });

        DB::statement("ALTER TABLE ai_test_case_checks ADD CONSTRAINT ai_test_case_checks_tool_check CHECK ((tool IS NOT NULL) = (kind IN ('must-use-tool', 'must-not-use-tool')))");

        Schema::create('ai_test_check_words', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_test_case_check_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('word');

            $table->unique(['ai_test_case_check_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_test_check_words');
        Schema::dropIfExists('ai_test_case_checks');
        Schema::dropIfExists('ai_test_case_turns');
        Schema::dropIfExists('ai_test_cases');
    }
};
