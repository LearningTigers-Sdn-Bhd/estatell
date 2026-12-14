<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use App\Models\User;
use App\Services\Landing\BlogMarkdown;
use Illuminate\Support\Facades\DB;

class UpdateBlogPostContent
{
    public function __construct(private BlogMarkdown $markdown, private RemoveUnusedBlogPostImages $removeUnusedImages) {}

    /**
     * Save the text of a post (the editor's Content tab), render its HTML again and, after the commit, delete the inline
     * images the text has stopped using (see RemoveUnusedBlogPostImages).
     */
    public function __invoke(User $admin, BlogPost $post, ?string $markdown): BlogPost
    {
        $markdown ??= '';

        return DB::transaction(function () use ($admin, $post, $markdown): BlogPost {
            $post = BlogPost::query()->lockForUpdate()->findOrFail($post->id);
            $oldMarkdown = $post->body_markdown;

            $post->update([
                'body_markdown' => $markdown,
                'body_html' => $this->markdown->toHtml($markdown),
            ]);

            activity()
                ->performedOn($post)
                ->causedBy($admin)
                ->event('blog-post.content-updated')
                ->log('Blog post content updated');

            // Image files cannot roll back, so they go only once the new text is saved.
            DB::afterCommit(fn () => ($this->removeUnusedImages)($post, $oldMarkdown, $markdown));

            return $post;
        });
    }
}
