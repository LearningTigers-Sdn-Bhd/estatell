<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Support\Facades\DB;

class ImportBlogPost
{
    public function __construct(
        private BlogPostSlug $slugs,
        private BlogMarkdown $markdown,
        private RemoveUnusedBlogPostImages $removeUnusedImages,
        private SaveBlogPostKeywords $saveKeywords,
    ) {}

    /**
     * Save both editor tabs from an imported `.md` file and render the HTML again. The slug follows the same lock as
     * UpdateBlogPost: it changes only while the post has never been published. Inline images neither the old nor the new
     * text uses are deleted after the commit, as on a Content save.
     *
     * @param  array{title: string, slug: string|null, excerpt: string, blog_category_id: int|null, seo_title: string|null, seo_description: string|null, keywords?: list<string>}  $data
     */
    public function __invoke(User $admin, BlogPost $post, array $data, string $markdown): BlogPost
    {
        return DB::transaction(function () use ($admin, $post, $data, $markdown): BlogPost {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            $oldMarkdown = $post->body_markdown;

            $slug = $post->published_at === null && filled($data['slug']) && $data['slug'] !== $post->slug
                ? $this->slugs->uniqueFrom($data['slug'], $post->id)
                : $post->slug;

            $post->update([
                'title' => $data['title'],
                'slug' => $slug,
                'excerpt' => $data['excerpt'],
                'blog_category_id' => $data['blog_category_id'],
                'seo_title' => $data['seo_title'],
                'seo_description' => $data['seo_description'],
                'body_markdown' => $markdown,
                'body_html' => $this->markdown->toHtml($markdown),
            ]);

            if (array_key_exists('keywords', $data)) {
                ($this->saveKeywords)($post, $data['keywords']);
            }

            // Image files cannot roll back, so they go only once the new text is saved.
            DB::afterCommit(fn () => ($this->removeUnusedImages)($post, $oldMarkdown, $markdown));

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.imported')
                ->log('Blog post imported');

            return $post;
        });
    }
}
