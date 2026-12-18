<?php

namespace App\Actions\Platform;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogPostSlug;
use Illuminate\Support\Facades\DB;

class UpdateBlogPost
{
    public function __construct(
        private BlogPostSlug $slugs,
        private CreateBlogCategory $createCategory,
        private SaveBlogPostKeywords $saveKeywords,
    ) {}

    /**
     * Save the editor's Details tab. The text is saved on its own by UpdateBlogPostContent. The slug changes only while
     * the post has never been published, so a link that search engines or readers already have keeps working. A
     * `category_name` typed in the Category picker wins over `blog_category_id`: the category with that name (case
     * ignored) is used, or a new one is added with `category_description`. `keywords` replaces the post's keywords when given.
     *
     * @param  array{title: string, slug?: string|null, excerpt: string, blog_category_id?: int|null, category_name?: string|null, category_description?: string|null, seo_title?: string|null, seo_description?: string|null, keywords?: list<string>}  $data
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
                'blog_category_id' => filled($data['category_name'] ?? null)
                    ? $this->categoryNamed($admin, (string) $data['category_name'], $data['category_description'] ?? null)
                    : $data['blog_category_id'] ?? null,
                'seo_title' => $data['seo_title'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
            ]);

            if (array_key_exists('keywords', $data)) {
                ($this->saveKeywords)($post, $data['keywords']);
            }

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.updated')
                ->log('Blog post updated');

            return $post;
        });
    }

    private function categoryNamed(User $admin, string $name, ?string $description): int
    {
        $id = BlogCategory::query()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id');

        return is_int($id) ? $id : ($this->createCategory)($admin, ['name' => $name, 'slug' => null, 'description' => $description])->id;
    }
}
