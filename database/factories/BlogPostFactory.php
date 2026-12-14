<?php

namespace Database\Factories;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Services\Landing\BlogMarkdown;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogPost>
 */
class BlogPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = rtrim(fake()->unique()->sentence(6), '.');
        $markdown = "## Why it matters\n\n".fake()->paragraph()."\n\n## What to do\n\n- ".fake()->sentence()."\n- ".fake()->sentence();

        return [
            'title' => $title,
            'slug' => Str::slug($title),
            'excerpt' => fake()->sentence(16),
            'body_markdown' => $markdown,
            'body_html' => app(BlogMarkdown::class)->toHtml($markdown),
            'status' => BlogPostStatus::Draft,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(['status' => BlogPostStatus::Published, 'published_at' => now()->subDay()]);
    }
}
