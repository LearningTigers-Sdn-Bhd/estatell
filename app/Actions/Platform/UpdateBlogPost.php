<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Support\Facades\DB;

class UpdateBlogPost
{
    public function __construct(private BlogPostSlug $slugs) {}

    /**
     * Save the editor's Details tab. The text is saved on its own by UpdateBlogPostContent. The slug changes only while
     * the post has never been published, so a link that search engines or readers already have keeps working.
     *
     * @param  array{title: string, slug?: string|null, excerpt: string, blog_category_id?: int|null, seo_title?: string|null, seo_description?: string|null}  $data
     */
    public function __invoke(User $admin, BlogPost $post, array $data): BlogPost
    {
        return DB::transaction(function () use ($admin, $post, $data): BlogPost {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            $slug = $post->published_at === null && filled($data['slug'] ?? null) && $data['slug'] !== $post->slug
                ? $this->slugs->uniqueFrom($data['slug'], $post->id)
                : $post->slug;

            $post->update([
                'title' => $data['title'],
                'slug' => $slug,
                'excerpt' => $data['excerpt'],
                'blog_category_id' => $data['blog_category_id'] ?? null,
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
