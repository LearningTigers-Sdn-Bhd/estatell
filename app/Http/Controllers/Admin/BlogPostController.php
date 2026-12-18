<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\CreateBlogPost;
use App\Actions\Platform\DeleteBlogPost;
use App\Actions\Platform\ImportBlogPost;
use App\Actions\Platform\PublishBlogPost;
use App\Actions\Platform\UnpublishBlogPost;
use App\Actions\Platform\UpdateBlogPost;
use App\Actions\Platform\UpdateBlogPostContent;
use App\Data\Platform\AdminBlogPostData;
use App\Data\Platform\AdminBlogPostRowData;
use App\Data\Platform\BlogCategoryOptionData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportBlogPostRequest;
use App\Http\Requests\Admin\PublishBlogPostRequest;
use App\Http\Requests\Admin\StoreBlogPostRequest;
use App\Http\Requests\Admin\UpdateBlogPostContentRequest;
use App\Http\Requests\Admin\UpdateBlogPostRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\BlogKeywordSuggestions;
use App\Services\Landing\BlogMarkdown;
use App\Services\Landing\BlogPostFile;
use App\Services\Landing\ServicePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlogPostController extends Controller
{
    /**
     * Every post, newest change first. The list is small, so it loads once and the page filters it.
     */
    public function index(): Response
    {
        return Inertia::render('admin/blog/index', [
            'posts' => AdminBlogPostRowData::collect(BlogPost::query()->with('category:id,name')->latest('updated_at')->latest('id')->get()),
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

    /**
     * The editor's Details tab: title, excerpt, cover, URL and search fields.
     */
    public function edit(BlogPost $blogPost, BlogKeywordSuggestions $keywordSuggestions): Response
    {
        return $this->renderTab($blogPost, 'details', $keywordSuggestions);
    }

    /**
     * The editor's Content tab: the text, in Rich text or Markdown.
     */
    public function content(BlogPost $blogPost, BlogKeywordSuggestions $keywordSuggestions): Response
    {
        return $this->renderTab($blogPost, 'content', $keywordSuggestions);
    }

    public function update(UpdateBlogPostRequest $request, BlogPost $blogPost, UpdateBlogPost $updatePost): RedirectResponse
    {
        $updatePost($request->user(), $blogPost, $request->fields());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post saved.')]);

        return to_route('admin.blog.edit', $blogPost);
    }

    public function updateContent(UpdateBlogPostContentRequest $request, BlogPost $blogPost, UpdateBlogPostContent $updateContent): RedirectResponse
    {
        $updateContent($request->user(), $blogPost, $request->markdown());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post saved.')]);

        return to_route('admin.blog.content', $blogPost);
    }

    /**
     * The HTML of unsaved text, for the preview rail. Rendered like a save, so the preview matches the public page.
     */
    public function preview(UpdateBlogPostContentRequest $request, BlogPost $blogPost, BlogMarkdown $markdown): JsonResponse
    {
        return response()->json(['html' => $markdown->toHtml($request->markdown() ?? '')]);
    }

    /**
     * Replace both tabs from a `.md` file, then back to the open tab.
     */
    public function import(ImportBlogPostRequest $request, BlogPost $blogPost, ImportBlogPost $importPost): RedirectResponse
    {
        $post = $importPost($request->user(), $blogPost, $request->fields(), $request->markdown());

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->slugIgnored()
            ? __('Post imported. The URL stays /blog/:slug because the post was published.', ['slug' => $post->slug])
            : __('Post imported.')]);

        return back(fallback: route('admin.blog.edit', $post));
    }

    /**
     * Download the saved post as a `.md` file.
     */
    public function export(BlogPost $blogPost, BlogPostFile $file): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($blogPost, $file): void {
                echo $file->write($blogPost->loadMissing(['category', 'keywords']));
            },
            $file->fileName($blogPost),
            ['Content-Type' => 'text/markdown; charset=UTF-8'],
        );
    }

    /**
     * Publish now, or schedule when the request has a time. Publishing a scheduled post now says which time it replaced.
     */
    public function publish(PublishBlogPostRequest $request, BlogPost $blogPost, PublishBlogPost $publishPost): RedirectResponse
    {
        $scheduledFor = $blogPost->published_at?->isFuture() ? $blogPost->published_at : null;
        $publishAt = $request->publishAt();
        $refusal = $publishPost($request->user(), $blogPost, $publishAt);

        Inertia::flash('toast', match (true) {
            $refusal !== null => ['type' => 'error', 'message' => $refusal->message()],
            $publishAt !== null => ['type' => 'success', 'message' => __('Post scheduled for :time.', ['time' => $publishAt->setTimezone(BlogPost::TIME_ZONE)->format('d M Y, H:i')])],
            $scheduledFor !== null => ['type' => 'success', 'message' => __('Published now instead of :time.', ['time' => $scheduledFor->setTimezone(BlogPost::TIME_ZONE)->format('d M Y, H:i')])],
            default => ['type' => 'success', 'message' => __('Post published.')],
        });

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    /**
     * Move a live post back to draft, or cancel a schedule.
     */
    public function unpublish(Request $request, BlogPost $blogPost, UnpublishBlogPost $unpublishPost): RedirectResponse
    {
        $scheduled = $blogPost->published_at?->isFuture() ?? false;

        Inertia::flash('toast', match (true) {
            ! $unpublishPost($request->user(), $blogPost) => ['type' => 'error', 'message' => __('This post is already a draft.')],
            $scheduled => ['type' => 'success', 'message' => __('Schedule cancelled. The post is a draft again.')],
            default => ['type' => 'success', 'message' => __('Post moved back to draft.')],
        });

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    public function destroy(Request $request, BlogPost $blogPost, DeleteBlogPost $deletePost): RedirectResponse
    {
        $deletePost($request->user(), $blogPost);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Post deleted.')]);

        return to_route('admin.blog.index');
    }

    /**
     * Both editor tabs share the post and the preview rail; only the Content tab needs the image upload limit, and only
     * the Details tab needs the category options and the keyword suggestions.
     */
    private function renderTab(BlogPost $blogPost, string $tab, BlogKeywordSuggestions $keywordSuggestions): Response
    {
        return Inertia::render('admin/blog/edit', [
            'tab' => $tab,
            'post' => AdminBlogPostData::fromModel($blogPost->loadMissing('keywords')),
            'blogUrl' => ServicePages::url('/blog'),
            'imageMaxKb' => BlogPost::IMAGE_MAX_KB,
            'categories' => BlogCategoryOptionData::collect(BlogCategory::query()->orderBy('name')->get(['id', 'name'])),
            'keywordSuggestions' => $keywordSuggestions->all(),
        ]);
    }
}
