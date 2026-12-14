<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UploadBlogPostImage
{
    /**
     * Store an image for the post body and return its URL for the Markdown. A later save of the text deletes it once
     * the text stops using it (RemoveUnusedBlogPostImages). The log is written first and the file stored last.
     */
    public function __invoke(User $admin, BlogPost $post, UploadedFile $file): string
    {
        return DB::transaction(function () use ($admin, $post, $file): string {
            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.image-uploaded')
                ->log('Blog post image uploaded');

            $media = $post->addMedia($file)
                ->usingFileName(Str::uuid().'.'.$file->guessExtension())
                ->toMediaCollection(BlogPost::IMAGES);

            return $media->getUrl('inline');
        });
    }
}
