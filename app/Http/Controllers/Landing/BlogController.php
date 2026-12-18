<?php

namespace App\Http\Controllers\Landing;

use App\Data\Platform\BlogCategoryLinkData;
use App\Data\Platform\BlogCategoryPageData;
use App\Data\Platform\BlogPostCardData;
use App\Data\Platform\BlogPostPageData;
use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\BlogTableOfContents;
use App\Services\Landing\RelatedBlogPosts;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public blog. Only published posts show; a draft or an unknown slug is a 404. A category page shows only while the
 * category has a published post. See docs/01-platform/11-blog.md#public-pages.
 */
class BlogController extends Controller
{
    public function index(): Response
    {
        $posts = BlogPost::query()->published()->with(['media', 'category'])->latest('published_at')->get();

        return Inertia::render('blog/index', [
            'posts' => BlogPostCardData::collect($posts),
            'categories' => $this->categoryLinks(),
        ]);
    }

    public function category(string $slug): Response
    {
        $category = BlogCategory::query()->withPublishedPosts()->where('slug', $slug)->firstOrFail();
        $posts = BlogPost::query()->published()->where('blog_category_id', $category->id)
            ->with(['media', 'category'])->latest('published_at')->get();

        return Inertia::render('blog/category', [
            'category' => BlogCategoryPageData::fromModel($category),
            'posts' => BlogPostCardData::collect($posts),
            'categories' => $this->categoryLinks(),
        ]);
    }

    public function show(string $slug, BlogTableOfContents $contents, RelatedBlogPosts $related): Response
    {
        $post = BlogPost::query()->published()->with(['media', 'category', 'keywords'])->where('slug', $slug)->firstOrFail();

        return Inertia::render('blog/show', [
            'post' => BlogPostPageData::fromModel($post, $contents),
            'related' => BlogPostCardData::collect($related->for($post)),
        ]);
    }

    /**
     * The pills: only categories with a published post, by name.
     *
     * @return list<BlogCategoryLinkData>
     */
    private function categoryLinks(): array
    {
        return array_values(BlogCategory::query()->withPublishedPosts()->orderBy('name')->get(['id', 'name', 'slug'])
            ->map(fn (BlogCategory $category): BlogCategoryLinkData => BlogCategoryLinkData::fromModel($category))
            ->all());
    }
}
