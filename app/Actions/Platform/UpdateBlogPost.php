<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Support\Facades\DB;

class UpdateBlogPost
{
    public function __construct(private BlogMarkdown $markdown, private BlogPostSlug $slugs) {}

    /**
     * Save changes and render the HTML again. The slug changes only while the post has never been published, so a link
     * that search engines or readers already have keeps working.
     *
     * @param  array{title: string, slug?: string|null, excerpt: string, body_markdown?: string|null, seo_title?: string|null, seo_description?: string|null}  $data
     */
    public function __invoke(User $admin, BlogPost $post, array $data): BlogPost
    {
        $markdown = $data['body_markdown'] ?? '';

        return DB::transaction(function () use ($admin, $post, $data, $markdown): BlogPost {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            $slug = $post->published_at === null && filled($data['slug'] ?? null) && $data['slug'] !== $post->slug
                ? $this->slugs->uniqueFrom($data['slug'], $post->id)
                : $post->slug;

            $post->update([
                'title' => $data['title'],
                'slug' => $slug,
                'excerpt' => $data['excerpt'],
                'body_markdown' => $markdown,
                'body_html' => $this->markdown->toHtml($markdown),
                'seo_title' => $data['seo_title'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
            ]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.updated')
                ->log('Blog post updated');

            return $post;
        });
    }
}
