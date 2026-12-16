<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The AI templates: rules as flows, their versions, and the finished prompt lines a guest chat reads.
 * See docs/35-ai-assistant/07-ai-templates.md#data-model.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('ai_rule_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_template_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('property_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedInteger('number')->nullable();
            $table->foreignId('based_on_version_id')->nullable()->constrained('ai_rule_versions')->restrictOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('build_failed_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_template_id', 'number']);
            $table->unique(['property_id', 'number']);
        });

        DB::statement('ALTER TABLE ai_rule_versions ADD CONSTRAINT ai_rule_versions_owner_check CHECK ((ai_template_id IS NULL) <> (property_id IS NULL))');
        DB::statement('ALTER TABLE ai_rule_versions ADD CONSTRAINT ai_rule_versions_published_check CHECK ((number IS NULL) = (published_at IS NULL))');
        DB::statement('CREATE UNIQUE INDEX ai_rule_versions_template_draft_unique ON ai_rule_versions (ai_template_id) WHERE number IS NULL AND ai_template_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX ai_rule_versions_property_draft_unique ON ai_rule_versions (property_id) WHERE number IS NULL AND property_id IS NOT NULL');

        Schema::create('ai_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_version_id')->constrained()->cascadeOnDelete();
            $table->uuid('key');
            $table->string('trigger');
            $table->text('question')->nullable();
            $table->unsignedInteger('position');
            $table->boolean('is_locked')->default(false);

            $table->unique(['ai_rule_version_id', 'key']);
        });

        DB::statement("ALTER TABLE ai_rules ADD CONSTRAINT ai_rules_question_check CHECK (trigger = 'when' OR question IS NULL)");

        Schema::create('ai_rule_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_id')->constrained()->cascadeOnDelete();
            $table->string('kind');
            $table->string('name');
            $table->text('wording')->nullable();
            $table->string('tool')->nullable();
            $table->integer('x');
            $table->integer('y');
        });

        Schema::create('ai_rule_block_needs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_block_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('wording');
        });

        Schema::create('ai_rule_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_block_id')->nullable()->constrained('ai_rule_blocks')->cascadeOnDelete();
            $table->string('exit');
            $table->foreignId('to_block_id')->constrained('ai_rule_blocks')->cascadeOnDelete();

            $table->unique(['from_block_id', 'exit']);
        });

        DB::statement("ALTER TABLE ai_rule_connections ADD CONSTRAINT ai_rule_connections_start_check CHECK ((from_block_id IS NULL) = (exit = 'start'))");
        DB::statement('CREATE UNIQUE INDEX ai_rule_connections_start_unique ON ai_rule_connections (ai_rule_id) WHERE from_block_id IS NULL');

        Schema::create('ai_rule_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->text('text');

            $table->index(['property_id', 'position']);
        });

        Schema::create('ai_rule_line_tools', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_rule_line_id')->constrained()->cascadeOnDelete();
            $table->string('tool');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rule_line_tools');
        Schema::dropIfExists('ai_rule_lines');
        Schema::dropIfExists('ai_rule_connections');
        Schema::dropIfExists('ai_rule_block_needs');
        Schema::dropIfExists('ai_rule_blocks');
        Schema::dropIfExists('ai_rules');
        Schema::dropIfExists('ai_rule_versions');
        Schema::dropIfExists('ai_templates');
    }
};
