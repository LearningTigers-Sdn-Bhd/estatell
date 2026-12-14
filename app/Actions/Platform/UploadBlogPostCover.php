<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UploadBlogPostCover
{
    /**
     * Store the cover image, replacing the one before it. The log is written first and the file stored last, because the
     * old cover's file is deleted on the way and cannot roll back.
     */
    public function __invoke(User $admin, BlogPost $post, UploadedFile $file): void
    {
        DB::transaction(function () use ($admin, $post, $file): void {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.cover-uploaded')
                ->log('Blog post cover uploaded');

            $post->addMedia($file)
                ->usingFileName(Str::uuid().'.'.$file->guessExtension())
                ->toMediaCollection(BlogPost::COVER);
        });
    }
}
