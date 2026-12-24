<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The property's own cost categories, next to the built-in ones. See docs/37-owner-statements/03-data-model.md. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_cost_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();
        });

        DB::statement('CREATE UNIQUE INDEX custom_cost_categories_property_name_unique ON custom_cost_categories (property_id, lower(name))');
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_cost_categories');
    }
};
