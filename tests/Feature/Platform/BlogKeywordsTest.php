<?php

use App\Models\BlogPost;
use App\Models\BlogPostKeyword;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @param  list<string>  $keywords
 * @return array<string, mixed>
 */
function blogKeywordsDetails(BlogPost $post, array $keywords): array
{
    return [
        'title' => $post->title,
        'slug' => $post->slug,
        'excerpt' => $post->excerpt,
        'seo_title' => '',
        'seo_description' => '',
        'keywords' => $keywords,
    ];
}

test('the details tab saves the keywords in order, trimmed', function () {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.blog.update', $post), blogKeywordsDetails($post, [' hotel direct booking ', 'booking engine Malaysia']))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.blog.edit', $post));

    expect($post->keywords()->pluck('keyword')->all())->toBe(['hotel direct booking', 'booking engine Malaysia']);
});

test('an empty list clears the keywords, and the same list writes nothing', function () {
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->put(route('admin.blog.update', $post), blogKeywordsDetails($post, ['hotel PMS']));
    $updatedAt = $post->refresh()->updated_at;

    $this->travel(5)->minutes();
    $this->actingAs($admin)->put(route('admin.blog.update', $post), blogKeywordsDetails($post, ['hotel PMS']));

    expect($post->refresh()->updated_at->equalTo($updatedAt))->toBeTrue();

    $this->actingAs($admin)->put(route('admin.blog.update', $post), blogKeywordsDetails($post, []));

    expect($post->keywords()->count())->toBe(0)
        ->and($post->refresh()->updated_at->isAfter($updatedAt))->toBeTrue();
});

test('too many, too long or repeated keywords are refused and nothing changes', function (array $keywords, string $field, string $message) {
    $post = BlogPost::factory()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->put(route('admin.blog.update', $post), blogKeywordsDetails($post, $keywords))
        ->assertSessionHasErrors([$field => $message]);

    expect(BlogPostKeyword::query()->count())->toBe(0);
})->with([
    'eleven' => [array_map(fn (int $n): string => "keyword {$n}", range(1, 11)), 'keywords', 'Use up to 10 keywords.'],
    'too long' => [[str_repeat('a', 61)], 'keywords.0', 'Each keyword can be up to 60 characters.'],
    'repeated, case ignored' => [['Hotel PMS', 'hotel pms'], 'keywords.0', 'Each keyword can be in the list only once.'],
]);

test('the editor shows the keywords and suggests those of other posts and the service pages', function () {
    $post = BlogPost::factory()->create();
    $post->keywords()->create(['keyword' => 'direct booking tips', 'position' => 1]);
    BlogPost::factory()->create()->keywords()->create(['keyword' => 'OTA commission', 'position' => 1]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.blog.edit', $post))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.keywords', ['direct booking tips'])
            ->where('keywordSuggestions', fn ($suggestions): bool => collect($suggestions)->contains('OTA commission')
                && collect($suggestions)->contains('direct booking tips')
                && collect($suggestions)->contains('hotel PMS Malaysia'))
        );
});

test('an import sets the keywords, and a file without them keeps the post\'s', function () {
    $post = BlogPost::factory()->create();
    $admin = User::factory()->admin()->create();
    $import = fn (string $frontMatter) => $this->actingAs($admin)->post(route('admin.blog.import', $post), [
        'file' => UploadedFile::fake()->createWithContent('post.md', "---\ntitle: Room rates\nexcerpt: Five rules.\n{$frontMatter}---\n\nText."),
    ]);

    $import("keywords:\n  - hotel room rates\n  - 2027\n")->assertSessionHasNoErrors();

    expect($post->keywords()->pluck('keyword')->all())->toBe(['hotel room rates', '2027']);

    $import('')->assertSessionHasNoErrors();

    expect($post->keywords()->pluck('keyword')->all())->toBe(['hotel room rates', '2027']);

    $import("keywords: just one string\n")->assertSessionHasErrors(['file' => 'Keywords must be a list.']);
});

test('an export writes the keywords and imports back to the same list', function () {
    $post = BlogPost::factory()->create(['body_markdown' => 'Text.']);
    $post->keywords()->createMany([['keyword' => 'hotel PMS', 'position' => 1], ['keyword' => 'night audit', 'position' => 2]]);
    $admin = User::factory()->admin()->create();

    $exported = $this->actingAs($admin)->get(route('admin.blog.export', $post))->streamedContent();

    expect($exported)->toContain("keywords:\n    - 'hotel PMS'\n    - 'night audit'\n");

    $post->keywords()->delete();
    $this->actingAs($admin)
        ->post(route('admin.blog.import', $post), ['file' => UploadedFile::fake()->createWithContent('post.md', $exported)])
        ->assertSessionHasNoErrors();

    expect($post->keywords()->pluck('keyword')->all())->toBe(['hotel PMS', 'night audit']);
});

test('the public post page carries its keywords', function () {
    $post = BlogPost::factory()->published()->create();
    $post->keywords()->createMany([['keyword' => 'hotel PMS', 'position' => 2], ['keyword' => 'direct booking', 'position' => 1]]);

    $this->get(route('blog.show', $post->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('post.keywords', ['direct booking', 'hotel PMS']));
});
