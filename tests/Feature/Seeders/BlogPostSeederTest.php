<?php

use App\Enums\BlogPostStatus;
use App\Http\Requests\Admin\UpdateBlogPostRequest;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\BlogPostFile;
use App\Services\Landing\ServicePages;
use Database\Seeders\BlogPostSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;

test('seeds three categories with their published posts', function () {
    $this->seed(BlogPostSeeder::class);

    expect(BlogCategory::query()->pluck('slug')->sort()->values()->all())->toBe(['direct-bookings', 'guest-experience', 'operations'])
        ->and(BlogCategory::query()->withCount('posts')->pluck('posts_count', 'slug')->all())->toEqual(['operations' => 7, 'direct-bookings' => 3, 'guest-experience' => 5])
        ->and(BlogPost::query()->published()->count())->toBe(15)
        ->and(BlogPost::query()->where('status', BlogPostStatus::Draft)->count())->toBe(0)
        ->and(BlogPost::query()->latest('published_at')->limit(3)->pluck('blog_category_id')->unique())->toHaveCount(3);
});

test('saves the keywords of a post file in order', function () {
    $this->seed(BlogPostSeeder::class);

    $post = BlogPost::query()->where('slug', 'mobile-key-vs-pin-for-hotels')->sole();

    expect($post->keywords()->pluck('keyword')->all())
        ->toBe(['mobile key vs PIN', 'hotel mobile key', 'hotel door PIN code', 'keyless entry hotel', 'smart lock for hotels']);
});

test('running it again adds nothing', function () {
    $this->seed(BlogPostSeeder::class);
    $this->seed(BlogPostSeeder::class);

    expect(BlogCategory::query()->count())->toBe(3)
        ->and(BlogPost::query()->count())->toBe(15);
});

test('every post file passes the editor rules and links only to public pages', function (string $path) {
    $file = app(BlogPostFile::class)->read(File::get($path));

    expect($file)->not->toBeNull();

    $fields = $file['fields'];
    $rules = collect(UpdateBlogPostRequest::fieldRules(BlogPost::factory()->make(['id' => 0])))->except('blog_category_id')->all();

    expect(Validator::make($fields, $rules)->errors()->all())->toBe([])
        ->and(basename($path, '.md'))->toBe($fields['slug'])
        ->and(basename(dirname($path)))->toBe($fields['category'])
        ->and(trim($file['markdown']))->not->toBe('');

    preg_match_all('/\]\((\/[^)\s]*)\)/', $file['markdown'], $links);
    $servicePages = array_map(fn (string $slug): string => "/services/{$slug}", ServicePages::slugs());

    expect(count($links[1]))->toBeLessThanOrEqual(1)
        ->and(array_diff($links[1], $servicePages))->toBe([]);
})->with(fn (): array => glob(dirname(__DIR__, 3).'/database/seeders/blog/*/*.md') ?: []);
