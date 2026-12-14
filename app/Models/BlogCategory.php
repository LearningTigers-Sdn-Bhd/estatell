<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\BlogCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A blog category. Platform content, so no property_id. Its page is `/blog/category/{slug}`. See
 * docs/01-platform/11-blog.md#categories.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'slug', 'description'])]
class BlogCategory extends Model
{
    /** @use HasFactory<BlogCategoryFactory> */
    use HasFactory;

    public const int SLUG_MAX_LENGTH = 80;

    /**
     * @return HasMany<BlogPost, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(BlogPost::class);
    }

    /**
     * Categories with at least one post the public may read. Only these get a pill and a public page.
     *
     * @param  Builder<BlogCategory>  $query
     */
    public function scopeWithPublishedPosts(Builder $query): void
    {
        $query->whereIn('id', BlogPost::query()->published()->whereNotNull('blog_category_id')->select('blog_category_id'));
    }
}
