<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\CreateBlogPost;
use App\Actions\Platform\DeleteBlogPost;
use App\Actions\Platform\PublishBlogPost;
use App\Actions\Platform\UnpublishBlogPost;
use App\Actions\Platform\UpdateBlogPost;
use App\Data\Platform\AdminBlogPostData;
use App\Data\Platform\AdminBlogPostRowData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBlogPostRequest;
use App\Http\Requests\Admin\UpdateBlogPostRequest;
use App\Models\BlogPost;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BlogPostController extends Controller
{
    /**
     * Every post, newest change first. The list is small, so it loads once and the page filters it.
     */
    public function index(): Response
    {
        return Inertia::render('admin/blog/index', [
            'posts' => AdminBlogPostRowData::collect(BlogPost::query()->latest('updated_at')->latest('id')->get()),
        ]);
    }

    /**
     * Start a draft from its title and excerpt, then open the editor.
     */
    public function store(StoreBlogPostRequest $request, CreateBlogPost $createPost): RedirectResponse
    {
        $post = $createPost($request->user(), $request->fields());

        return to_route('admin.blog.edit', $post);
    }

    public function edit(BlogPost $blogPost): Response
    {
        return Inertia::render('admin/blog/edit', [
            'post' => AdminBlogPostData::fromModel($blogPost),
            'imageMaxKb' => BlogPost::IMAGE_MAX_KB,
        ]);
    }

    public function update(UpdateBlogPostRequest $request, BlogPost $blogPost, UpdateBlogPost $updatePost): RedirectResponse
    {
        $updatePost($request->user(), $blogPost, $request->fields());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post saved.')]);

        return to_route('admin.blog.edit', $blogPost);
    }

    public function publish(Request $request, BlogPost $blogPost, PublishBlogPost $publishPost): RedirectResponse
    {
        $refusal = $publishPost($request->user(), $blogPost);

        Inertia::flash('toast', $refusal === null
            ? ['type' => 'success', 'message' => __('Post published.')]
            : ['type' => 'error', 'message' => $refusal->message()]);

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    public function unpublish(Request $request, BlogPost $blogPost, UnpublishBlogPost $unpublishPost): RedirectResponse
    {
        Inertia::flash('toast', $unpublishPost($request->user(), $blogPost)
            ? ['type' => 'success', 'message' => __('Post moved back to draft.')]
            : ['type' => 'error', 'message' => __('This post is already a draft.')]);

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    public function destroy(Request $request, BlogPost $blogPost, DeleteBlogPost $deletePost): RedirectResponse
    {
        $deletePost($request->user(), $blogPost);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post deleted.')]);

        return to_route('admin.blog.index');
    }
}
