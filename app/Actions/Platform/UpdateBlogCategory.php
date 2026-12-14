<?php

namespace App\Actions\Platform;

use App\Models\BlogCategory;
use App\Models\User;
use App\Services\Landing\BlogCategorySlug;
use Illuminate\Support\Facades\DB;

class UpdateBlogCategory
{
    public function __construct(private BlogCategorySlug $slugs) {}

    /**
     * Save the name, URL and description. The URL changes only while no published post uses the category, because its
     * page is public then. An empty slug keeps the current one.
     *
     * @param  array{name: string, slug: string|null, description: string|null}  $data
     */
    public function __invoke(User $admin, BlogCategory $category, array $data): BlogCategory
    {
        return DB::transaction(function () use ($admin, $category, $data): BlogCategory {
            $category = BlogCategory::query()->lockForUpdate()->findOrFail($category->id);
            $slug = filled($data['slug']) && $data['slug'] !== $category->slug && ! $this->slugs->isLocked($category)
                ? $data['slug']
                : $category->slug;

            $category->update(['name' => $data['name'], 'slug' => $slug, 'description' => $data['description']]);

            if ($category->wasChanged()) {
                activity()
                    ->performedOn($category)
                    ->causedBy($admin)
                    ->event('blog-category.updated')
                    ->withProperties(['changed' => array_keys($category->getChanges())])
                    ->log('Blog category updated');
            }

            return $category;
        });
    }
}
