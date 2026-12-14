<?php

namespace App\Http\Controllers\Landing;

use App\Data\Platform\BlogPostCardData;
use App\Data\Platform\BlogPostPageData;
use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Services\Landing\BlogTableOfContents;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public blog. Only published posts show; a draft or an unknown slug is a 404.
 */
class BlogController extends Controller
{
    public function index(): Response
    {
        $posts = BlogPost::query()->published()->with('media')->latest('published_at')->get();

        return Inertia::render('blog/index', [
            'posts' => BlogPostCardData::collect($posts),
        ]);
    }

    public function show(string $slug, BlogTableOfContents $contents): Response
    {
        $post = BlogPost::query()->published()->with('media')->where('slug', $slug)->firstOrFail();

        return Inertia::render('blog/show', [
            'post' => BlogPostPageData::fromModel($post, $contents),
        ]);
    }
}
