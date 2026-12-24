<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The built-in cost categories a property turned off. See docs/37-owner-statements/03-data-model.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hidden_cost_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('category');
            $table->timestamps();

            $table->unique(['property_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hidden_cost_categories');
    }
};
