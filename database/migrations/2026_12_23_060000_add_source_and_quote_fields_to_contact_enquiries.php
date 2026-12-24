<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The website an enquiry came from, and the fields the longer enquiry form collects. Every enquiry before this came
 * from the Estatell form, and has no answers for the new fields.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_enquiries', function (Blueprint $table) {
            $table->string('source', 20)->default('estatell');
            $table->string('department', 30)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('property_type', 30)->nullable();
            $table->unsignedSmallInteger('location_count')->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('timeline', 30)->nullable();
            $table->string('current_system', 150)->nullable();
            $table->string('location', 255)->nullable()->change();
            $table->text('message')->nullable()->change();
        });

        Schema::create('contact_enquiry_interests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_enquiry_id')->constrained()->cascadeOnDelete();
            $table->string('interest', 40);

            $table->unique(['contact_enquiry_id', 'interest']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_enquiry_interests');

        DB::table('contact_enquiries')->whereNull('location')->update(['location' => '']);
        DB::table('contact_enquiries')->whereNull('message')->update(['message' => '']);

        Schema::table('contact_enquiries', function (Blueprint $table) {
            $table->string('location', 255)->nullable(false)->change();
            $table->text('message')->nullable(false)->change();
            $table->dropColumn(['source', 'department', 'job_title', 'property_type', 'location_count', 'country_code', 'timeline', 'current_system']);
        });
    }
};
