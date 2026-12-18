<?php

namespace Database\Seeders;

use App\Actions\Platform\SaveBlogPostKeywords;
use App\Enums\BlogPostStatus;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogPostFile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

class BlogPostSeeder extends Seeder
{
    /**
     * The categories, by slug. Each has a folder of posts in `database/seeders/blog/{slug}/`.
     *
     * @var array<string, array{name: string, description: string}>
     */
    public const array CATEGORIES = [
        'operations' => [
            'name' => 'Front desk & operations',
            'description' => 'Daily routines for the front desk, night audit and housekeeping at small hotels, hostels and homestays.',
        ],
        'direct-bookings' => [
            'name' => 'Direct bookings & distribution',
            'description' => 'How small properties win more direct bookings and keep OTA calendars in step.',
        ],
        'guest-experience' => [
            'name' => 'Guest experience',
            'description' => 'Check-in, guest messages and the small touches that make guests come back.',
        ],
    ];

    /**
     * Seed the blog's starter posts: three categories of published posts. Each post is a `.md` file in the
     * editor's import format (see BlogPostFile), so it can be edited here or imported in the admin. The posts take turns
     * by category, a few days apart, so the list mixes them. Safe to run again: an existing category or post slug is left
     * as it is. Not called by DatabaseSeeder.
     */
    public function run(BlogPostFile $files, BlogMarkdown $markdown, SaveBlogPostKeywords $saveKeywords): void
    {
        $categoryIds = [];

        foreach (self::CATEGORIES as $slug => $category) {
            $categoryIds[$slug] = BlogCategory::query()->firstOrCreate(['slug' => $slug], $category)->id;
        }

        foreach ($this->postFiles() as $index => $path) {
            $file = $files->read(File::get($path)) ?? throw new RuntimeException("The front matter of {$path} is not valid YAML.");
            $fields = $file['fields'];

            if (BlogPost::query()->where('slug', $fields['slug'])->exists()) {
                continue;
            }

            DB::transaction(function () use ($fields, $file, $path, $index, $categoryIds, $markdown, $saveKeywords): void {
                $post = BlogPost::query()->create([
                    'title' => $fields['title'],
                    'slug' => $fields['slug'],
                    'excerpt' => $fields['excerpt'],
                    'blog_category_id' => $categoryIds[$fields['category']] ?? throw new RuntimeException("{$path} names an unknown category."),
                    'seo_title' => $fields['seo_title'] ?? null,
                    'seo_description' => $fields['seo_description'] ?? null,
                    'body_markdown' => $file['markdown'],
                    'body_html' => $markdown->toHtml($file['markdown']),
                    'status' => BlogPostStatus::Published,
                    'published_at' => now(BlogPost::TIME_ZONE)->subDays(2 + ($index * 4))->setTime(9, 0)->utc(),
                ]);

                $saveKeywords($post, $fields['keywords'] ?? []);
            });
        }
    }

    /**
     * Every post file, newest first: the first file of each category, then the second of each, and so on.
     *
     * @return list<string>
     */
    public function postFiles(): array
    {
        $byCategory = array_map(
            fn (string $slug): array => collect(File::files(database_path("seeders/blog/{$slug}")))
                ->filter(fn ($file): bool => $file->getExtension() === 'md')
                ->map(fn ($file): string => $file->getPathname())
                ->sort()
                ->values()
                ->all(),
            array_keys(self::CATEGORIES),
        );

        return array_values(array_filter(array_merge(...array_map(null, ...$byCategory))));
    }
}
