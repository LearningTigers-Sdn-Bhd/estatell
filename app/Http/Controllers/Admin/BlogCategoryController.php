<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\CreateBlogCategory;
use App\Actions\Platform\DeleteBlogCategory;
use App\Actions\Platform\UpdateBlogCategory;
use App\Data\Platform\AdminBlogCategoryData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BlogCategoryRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Blog › Categories. See docs/01-platform/11-blog.md#categories.
 */
class BlogCategoryController extends Controller
{
    /**
     * Every category by name. The list is small, so it loads once.
     */
    public function index(): Response
    {
        $categories = BlogCategory::query()
            ->withCount(['posts', 'posts as published_posts_count' => $this->onlyPublished(...)])
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/blog/categories', [
            'categories' => AdminBlogCategoryData::collect($categories),
        ]);
    }

    public function store(BlogCategoryRequest $request, CreateBlogCategory $createCategory): RedirectResponse
    {
        $category = $createCategory($request->user(), $request->fields());

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name added.', ['name' => $category->name])]);

        return back();
    }

    public function update(BlogCategoryRequest $request, BlogCategory $blogCategory, UpdateBlogCategory $updateCategory): RedirectResponse
    {
        $updateCategory($request->user(), $blogCategory, $request->fields());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category saved.')]);

        return back();
    }

    public function destroy(Request $request, BlogCategory $blogCategory, DeleteBlogCategory $deleteCategory): RedirectResponse
    {
        Inertia::flash('toast', $deleteCategory($request->user(), $blogCategory)
            ? ['type' => 'success', 'message' => __(':name deleted.', ['name' => $blogCategory->name])]
            : ['type' => 'error', 'message' => __(':name still has posts. Move them first.', ['name' => $blogCategory->name])]);

        return back();
    }

    /**
     * @param  Builder<BlogPost>  $posts
     */
    private function onlyPublished(Builder $posts): void
    {
        $posts->published();
    }
}
