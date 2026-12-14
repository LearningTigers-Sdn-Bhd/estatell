<?php

use App\Actions\Platform\UpdateBlogCategory;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

test('an admin sees every category with its post count and URL lock', function () {
    $pricing = BlogCategory::factory()->create(['name' => 'Pricing']);
    BlogCategory::factory()->create(['name' => 'Front desk']);
    BlogPost::factory()->published()->for($pricing, 'category')->create();
    BlogPost::factory()->for($pricing, 'category')->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.blog.categories.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/blog/categories')
            ->has('categories', 2)
            ->where('categories.0.name', 'Front desk')
            ->where('categories.0.postsCount', 0)
            ->where('categories.0.slugLocked', false)
            ->where('categories.1.name', 'Pricing')
            ->where('categories.1.postsCount', 2)
            ->where('categories.1.slugLocked', true)
        );
});

test('an admin adds a category and an empty URL is made from the name', function () {
    BlogCategory::factory()->create(['name' => 'Other', 'slug' => 'running-a-homestay']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.categories.store'), ['name' => 'Running a homestay', 'slug' => '', 'description' => 'Tips for owners.'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Running a homestay added.']);

    expect(BlogCategory::query()->where('name', 'Running a homestay')->sole())
        ->slug->toBe('running-a-homestay-2')
        ->description->toBe('Tips for owners.');
    expect(Activity::query()->where('event', 'blog-category.created')->count())->toBe(1);
});

test('a category name is unique ignoring case and the URL must be a slug', function () {
    BlogCategory::factory()->create(['name' => 'Pricing', 'slug' => 'pricing']);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.blog.categories.store'), ['name' => 'pricing', 'slug' => 'Not A Slug'])
        ->assertSessionHasErrors([
            'name' => 'Another category already has this name.',
            'slug' => 'Use lower-case letters, numbers and single dashes only.',
        ]);

    expect(BlogCategory::query()->count())->toBe(1);
});

test('the URL of a category changes only while no published post uses it', function () {
    $admin = User::factory()->admin()->create();
    $category = BlogCategory::factory()->create(['name' => 'Pricing', 'slug' => 'pricing']);

    app(UpdateBlogCategory::class)($admin, $category, ['name' => 'Room pricing', 'slug' => 'room-pricing', 'description' => null]);
    expect($category->refresh())->name->toBe('Room pricing')->slug->toBe('room-pricing');

    BlogPost::factory()->published()->for($category, 'category')->create();
    app(UpdateBlogCategory::class)($admin, $category, ['name' => 'Rates', 'slug' => 'rates', 'description' => null]);

    expect($category->refresh())->name->toBe('Rates')->slug->toBe('room-pricing');
});

test('a category in use cannot be deleted, and an empty one can', function () {
    $admin = User::factory()->admin()->create();
    $used = BlogCategory::factory()->create(['name' => 'Pricing']);
    BlogPost::factory()->for($used, 'category')->create();
    $empty = BlogCategory::factory()->create(['name' => 'Front desk']);

    $this->actingAs($admin)
        ->delete(route('admin.blog.categories.destroy', $used))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Pricing still has posts. Move them first.']);

    $this->actingAs($admin)
        ->delete(route('admin.blog.categories.destroy', $empty))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Front desk deleted.']);

    expect(BlogCategory::query()->pluck('name')->all())->toBe(['Pricing']);
    expect(Activity::query()->where('event', 'blog-category.deleted')->count())->toBe(1);
});

test('staff and guests cannot reach blog categories', function () {
    $category = BlogCategory::factory()->create();

    $this->get(route('admin.blog.categories.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('admin.blog.categories.index'))->assertNotFound();
    $this->post(route('admin.blog.categories.store'), ['name' => 'New'])->assertNotFound();
    $this->put(route('admin.blog.categories.update', $category), ['name' => 'New'])->assertNotFound();
    $this->delete(route('admin.blog.categories.destroy', $category))->assertNotFound();

    expect(BlogCategory::query()->count())->toBe(1);
});
