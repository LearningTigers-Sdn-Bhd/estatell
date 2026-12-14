<?php

namespace App\Actions\Platform;

use App\Models\BlogCategory;
use App\Models\User;
use App\Services\Landing\BlogCategorySlug;
use Illuminate\Support\Facades\DB;

class CreateBlogCategory
{
    public function __construct(private BlogCategorySlug $slugs) {}

    /**
     * Add a category. With no slug, one is made from the name.
     *
     * @param  array{name: string, slug: string|null, description: string|null}  $data
     */
    public function __invoke(User $admin, array $data): BlogCategory
    {
        return DB::transaction(function () use ($admin, $data): BlogCategory {
            $category = BlogCategory::query()->create([
                'name' => $data['name'],
                'slug' => $this->slugs->uniqueFrom(filled($data['slug']) ? $data['slug'] : $data['name']),
                'description' => $data['description'],
            ]);

            activity()
                ->performedOn($category)
                ->causedBy($admin)
                ->event('blog-category.created')
                ->log('Blog category created');

            return $category;
        });
    }
}
