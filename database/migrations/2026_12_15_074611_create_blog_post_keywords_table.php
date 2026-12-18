<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The search keywords of a blog post, in the order the admin put them. A post has at most 10, each written once (case
 * ignored). Platform content: no property_id. Deleting a post deletes its keywords.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_post_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('keyword', 60);
            $table->unsignedSmallInteger('position');
        });

        DB::statement('CREATE UNIQUE INDEX blog_post_keywords_post_keyword_lower_unique ON blog_post_keywords (blog_post_id, lower(keyword))');
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_keywords');
    }
};
