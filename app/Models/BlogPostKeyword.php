<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One search keyword of a blog post. Written as the post page's keywords meta tag. See
 * docs/01-platform/11-blog.md#keywords.
 *
 * @property int $id
 * @property int $blog_post_id
 * @property string $keyword
 * @property int $position
 */
#[Fillable(['keyword', 'position'])]
class BlogPostKeyword extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<BlogPost, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(BlogPost::class, 'blog_post_id');
    }
}
