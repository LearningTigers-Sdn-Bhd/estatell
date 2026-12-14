<?php

namespace App\Services\Platform;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\DefaultPathGenerator;

/**
 * Keeps blog post images under `blog/` on the public media disk, so robots.txt can let crawlers reach blog images
 * (`/storage/blog/`) and keep every other public image, such as booking site photos, out of image search.
 */
class BlogMediaPathGenerator extends DefaultPathGenerator
{
    protected function getBasePath(Media $media): string
    {
        return 'blog/'.parent::getBasePath($media);
    }
}
