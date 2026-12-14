<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class UploadBlogPostCover
{
    /**
     * Store the cover image, replacing the one before it.
     */
    public function __invoke(User $admin, BlogPost $post, UploadedFile $file): void
    {
        $post->addMedia($file)
            ->usingFileName(Str::uuid().'.'.$file->guessExtension())
            ->toMediaCollection(BlogPost::COVER);

        activity()
            ->performedOn($post)
            ->causedBy($admin)
            ->event('blog-post.cover-uploaded')
            ->log('Blog post cover uploaded');
    }
}
