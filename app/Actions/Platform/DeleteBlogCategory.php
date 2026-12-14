<?php

namespace App\Actions\Platform;

use App\Models\BlogCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteBlogCategory
{
    /**
     * Delete a category no post uses. Returns false, and writes nothing, while any post (drafts too) is in it.
     */
    public function __invoke(User $admin, BlogCategory $category): bool
    {
        return DB::transaction(function () use ($admin, $category): bool {
            $category = BlogCategory::query()->lockForUpdate()->findOrFail($category->id);

            if ($category->posts()->exists()) {
                return false;
            }

            activity()
                ->performedOn($category)
                ->causedBy($admin)
                ->event('blog-category.deleted')
                ->withProperties(['name' => $category->name, 'slug' => $category->slug])
                ->log('Blog category deleted');

            $category->delete();

            return true;
        });
    }
}
