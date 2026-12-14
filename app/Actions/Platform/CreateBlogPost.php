<?php

namespace App\Actions\Platform;

use App\Enums\BlogPostStatus;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Support\Facades\DB;

class CreateBlogPost
{
    public function __construct(private BlogMarkdown $markdown, private BlogPostSlug $slugs) {}

    /**
     * Save a new post as a draft. With no slug, one is made from the title. The text may come later, in the editor.
     *
     * @param  array{title: string, slug?: string|null, excerpt: string, body_markdown?: string|null, seo_title?: string|null, seo_description?: string|null}  $data
     */
    public function __invoke(User $admin, array $data): BlogPost
    {
        $markdown = $data['body_markdown'] ?? '';

        return DB::transaction(function () use ($admin, $data, $markdown): BlogPost {
            $post = BlogPost::query()->create([
                'title' => $data['title'],
                'slug' => $this->slugs->uniqueFrom(filled($data['slug'] ?? null) ? $data['slug'] : $data['title']),
                'excerpt' => $data['excerpt'],
                'body_markdown' => $markdown,
                'body_html' => $this->markdown->toHtml($markdown),
                'seo_title' => $data['seo_title'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
                'status' => BlogPostStatus::Draft,
            ]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.created')
                ->log('Blog post created');

            return $post;
        });
    }
}
