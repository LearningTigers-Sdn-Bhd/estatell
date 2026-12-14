<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Platform\RemoveBlogPostCover;
use App\Actions\Platform\UploadBlogPostCover;
use App\Actions\Platform\UploadBlogPostImage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadBlogPostImageRequest;
use App\Models\BlogPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BlogPostImageController extends Controller
{
    public function storeCover(UploadBlogPostImageRequest $request, BlogPost $blogPost, UploadBlogPostCover $uploadCover): RedirectResponse
    {
        $uploadCover($request->user(), $blogPost, $request->file('image'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Cover image uploaded.')]);

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    public function destroyCover(Request $request, BlogPost $blogPost, RemoveBlogPostCover $removeCover): RedirectResponse
    {
        if ($removeCover($request->user(), $blogPost)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Cover image removed.')]);
        }

        return back(fallback: route('admin.blog.edit', $blogPost));
    }

    /**
     * An image for the post body. The editor asks for it without a page visit and puts the returned URL in the text.
     */
    public function store(UploadBlogPostImageRequest $request, BlogPost $blogPost, UploadBlogPostImage $uploadImage): JsonResponse
    {
        return response()->json(['url' => $uploadImage($request->user(), $blogPost, $request->file('image'))]);
    }
}
