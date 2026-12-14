<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Posts for the public blog. Platform content: no property, so no property_id. The Markdown is the source; the HTML is
 * rendered from it on every save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('slug', 160)->unique();
            $table->string('excerpt', 300);
            $table->text('body_markdown');
            $table->text('body_html');
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'published_at']);
        });

        DB::statement("ALTER TABLE blog_posts ADD CONSTRAINT blog_posts_published_at_check CHECK (status <> 'published' OR published_at IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_posts');
    }
};
