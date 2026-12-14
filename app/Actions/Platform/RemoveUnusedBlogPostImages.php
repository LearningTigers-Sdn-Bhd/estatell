<?php

namespace App\Actions\Platform;

use App\Models\BlogPost;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class RemoveUnusedBlogPostImages
{
    /**
     * Delete the post's inline images that neither the text before this save nor the text after it uses. An image the
     * old text still used stays one more save, so undo in the editor can bring it back without a broken link. An image
     * is matched by its stored file name (a UUID), which every URL of the image holds.
     *
     * @return int The number of images deleted.
     */
    public function __invoke(BlogPost $post, string $oldMarkdown, string $newMarkdown): int
    {
        $unused = $post->getMedia(BlogPost::IMAGES)->reject(function (Media $media) use ($oldMarkdown, $newMarkdown): bool {
            $key = pathinfo($media->file_name, PATHINFO_FILENAME);

            return str_contains($oldMarkdown, $key) || str_contains($newMarkdown, $key);
        });

        $unused->each(fn (Media $media) => $media->delete());

        return $unused->count();
    }
}
