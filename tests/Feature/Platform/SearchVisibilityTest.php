<?php

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Landing\AudiencePages;
use App\Services\Landing\ServicePages;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['app.url' => 'https://estatell.example']);
});

test('every service page is public, indexable and renders its slug', function () {
    $this->withoutVite();

    expect(ServicePages::slugs())->not->toBeEmpty();

    foreach (ServicePages::slugs() as $slug) {
        $this->get(route('services.show', $slug))
            ->assertOk()
            ->assertDontSee('noindex', false)
            ->assertInertia(fn (Assert $page) => $page->component('services/show')->where('slug', $slug));
    }
});

test('every audience page is public, indexable and renders its slug', function () {
    $this->withoutVite();

    expect(AudiencePages::slugs())->not->toBeEmpty();

    foreach (AudiencePages::slugs() as $slug) {
        $this->get(route('for.show', $slug))
            ->assertOk()
            ->assertDontSee('noindex', false)
            ->assertInertia(fn (Assert $page) => $page->component('for/show')->where('slug', $slug));
    }
});

test('audience pages have their own title, description and keywords, and link only to services that exist', function () {
    $audiences = collect(AudiencePages::all());
    $services = collect(ServicePages::all());

    expect($audiences->pluck('metaTitle')->merge($services->pluck('metaTitle'))->duplicates())->toBeEmpty()
        ->and($audiences->pluck('description')->merge($services->pluck('description'))->duplicates())->toBeEmpty()
        ->and($audiences->filter(fn (array $audience): bool => blank($audience['keywords'] ?? null))->pluck('slug'))->toBeEmpty();

    $audiences->each(function (array $audience) {
        $links = [
            ...$audience['related'],
            ...collect($audience['day']['steps'])->pluck('link.slug')->filter(),
            ...collect($audience['special']['points'])->pluck('link.slug')->filter(),
        ];

        expect($audience['related'])->not->toBeEmpty()
            ->and(array_diff($links, ServicePages::slugs()))->toBeEmpty();
    });
});

test('an unknown audience slug is a 404', function () {
    $this->withoutVite();

    $this->get('/for/does-not-exist')->assertNotFound();
});

test('the old audience URLs without the -pms ending redirect for good to the new ones', function () {
    foreach (['boutique-hotels', 'hostels', 'capsule-hotels', 'lodges', 'budget-hotels'] as $oldSlug) {
        $this->get("/for/{$oldSlug}")->assertStatus(301)->assertRedirect("/for/{$oldSlug}-pms");
    }

    expect(AudiencePages::slugs())->toBe(['boutique-hotels-pms', 'hostels-pms', 'capsule-hotels-pms', 'lodges-pms', 'budget-hotels-pms']);
});

test('the contact page is indexable', function () {
    $this->withoutVite();

    $this->get(route('contact'))->assertOk()->assertDontSee('noindex', false);
});

test('service pages have their own title and description, and link only to other services that exist', function () {
    $services = collect(ServicePages::all());

    expect($services->pluck('metaTitle')->duplicates())->toBeEmpty()
        ->and($services->pluck('description')->duplicates())->toBeEmpty()
        ->and($services->filter(fn (array $service): bool => blank($service['keywords'] ?? null))->pluck('slug'))->toBeEmpty();

    $services->each(function (array $service) {
        $links = [...$service['related'], ...collect($service['features'])->pluck('link.slug')->filter()];

        expect($links)->not->toContain($service['slug'])
            ->and(array_diff($links, ServicePages::slugs()))->toBeEmpty();
    });
});

test('the home page and every service and audience page have a 1200 x 630 share image', function () {
    $audienceImages = array_map(fn (string $slug): string => "for-{$slug}", AudiencePages::slugs());

    foreach (['home', ...ServicePages::slugs(), ...$audienceImages] as $name) {
        $path = public_path("images/share/{$name}.jpg");

        expect($path)->toBeFile()
            ->and(array_slice((array) getimagesize($path), 0, 2))->toBe([1200, 630]);
    }
});

test('an unknown service slug is a 404', function () {
    $this->withoutVite();

    $this->get('/services/does-not-exist')->assertNotFound();
});

test('sitemap.xml lists the home page, every service and audience page and the legal pages', function () {
    $response = $this->get('/sitemap.xml')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $paths = [
        '/',
        ...array_map(fn (string $slug) => "/services/{$slug}", ServicePages::slugs()),
        ...array_map(fn (string $slug) => "/for/{$slug}", AudiencePages::slugs()),
        '/terms-and-conditions',
        '/privacy-policy',
    ];

    foreach ($paths as $path) {
        $response->assertSee("<loc>https://estatell.example{$path}</loc>", false);
    }
});

test('sitemap.xml and llms.txt list the blog and every published post, never a draft', function () {
    $post = BlogPost::factory()->published()->create(['title' => 'Selling direct', 'excerpt' => 'How to sell direct.']);
    $draft = BlogPost::factory()->create();

    $this->get('/sitemap.xml')
        ->assertSee('<loc>https://estatell.example/blog</loc>', false)
        ->assertSee("<loc>https://estatell.example/blog/{$post->slug}</loc><lastmod>", false)
        ->assertDontSee($draft->slug);

    $this->get('/llms.txt')
        ->assertSee('## Blog')
        ->assertSee("- [Selling direct](https://estatell.example/blog/{$post->slug}): How to sell direct.", false)
        ->assertDontSee($draft->slug);
});

test('sitemap.xml and llms.txt list only categories with a published post', function () {
    $pricing = BlogCategory::factory()->create(['name' => 'Pricing', 'slug' => 'pricing', 'description' => 'Setting room rates.']);
    BlogPost::factory()->published()->for($pricing, 'category')->create();
    BlogPost::factory()->for(BlogCategory::factory()->state(['slug' => 'drafts-only']), 'category')->create();

    $this->get('/sitemap.xml')
        ->assertSee('<loc>https://estatell.example/blog/category/pricing</loc><lastmod>', false)
        ->assertDontSee('drafts-only');

    $this->get('/llms.txt')
        ->assertSee('## Blog categories')
        ->assertSee('- [Pricing](https://estatell.example/blog/category/pricing): Setting room rates.', false)
        ->assertDontSee('drafts-only');
});

test('llms.txt names every service with its page URL', function () {
    $response = $this->get('/llms.txt')->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/plain');
    $response->assertSee('# Estatell');

    foreach (ServicePages::all() as $service) {
        $response->assertSee("[{$service['name']}](https://estatell.example/services/{$service['slug']})", false);
    }
});

test('llms.txt names every audience page with its URL', function () {
    $response = $this->get('/llms.txt')->assertOk()->assertSee("## Who it's for", false);

    foreach (AudiencePages::all() as $audience) {
        $response->assertSee("[{$audience['name']}](https://estatell.example/for/{$audience['slug']})", false);
    }
});

test('absolute URLs come from APP_URL, never from the request host', function () {
    $this->withoutVite();

    $this->withHeader('Host', 'evil.test')->get('/sitemap.xml')->assertDontSee('evil.test')->assertSee('https://estatell.example');
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('siteUrl', 'https://estatell.example'));
});

test('in production robots.txt lets crawlers reach the public pages and points at the sitemap', function () {
    $this->app['env'] = 'production';

    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Allow: /services/')
        ->assertSee('Allow: /for/')
        ->assertSee('Allow: /blog')
        ->assertSee('Allow: /sitemap.xml')
        ->assertSee('Allow: /llms.txt')
        ->assertSee('Allow: /build/')
        ->assertSee('Allow: /images/')
        ->assertSee('Allow: /storage/blog/')
        ->assertDontSee('Allow: /storage/\n', false)
        ->assertSee('Allow: /favicon.ico')
        ->assertSee('Allow: /icon.png')
        ->assertSee('Sitemap: https://estatell.example/sitemap.xml');
});

test('outside production robots.txt blocks every crawler', function () {
    $this->get('/robots.txt')
        ->assertOk()
        ->assertSee('Disallow: /')
        ->assertDontSee('Allow:')
        ->assertDontSee('Sitemap:');
});

test('the public pages, the blog included, are rendered on the server and the staff app is not', function () {
    config(['inertia.ssr.enabled' => true, 'inertia.ssr.ensure_bundle_exists' => false]);
    Http::fake(['*' => Http::response(['head' => [], 'body' => '<div id="app">Rendered on the server</div>'])]);
    $this->withoutVite();
    $category = BlogCategory::factory()->create(['slug' => 'pricing']);
    $post = BlogPost::factory()->published()->for($category, 'category')->create();

    foreach (['/', '/for/hostels-pms', '/blog', '/blog/category/pricing', "/blog/{$post->slug}"] as $path) {
        $this->get($path)->assertOk()->assertSee('Rendered on the server');
    }

    Http::assertSentCount(5);

    $this->get(route('login'))->assertOk()->assertDontSee('Rendered on the server');
    Http::assertSentCount(5);
});

test('Google Tag Manager loads on the public pages only, and only when a container is set', function () {
    $this->withoutVite();

    $this->get('/')->assertOk()->assertDontSee('googletagmanager.com', false);

    config(['services.google_tag_manager.container_id' => 'GTM-TEST123']);

    $this->get('/')->assertOk()->assertSee('GTM-TEST123')->assertSee('googletagmanager.com/ns.html?id=GTM-TEST123', false)
        ->assertSee("document.addEventListener('inertia:navigate'", false);
    $this->get(route('contact'))->assertOk()->assertSee('GTM-TEST123');
    $this->get(route('login'))->assertOk()->assertDontSee('GTM-TEST123');
});
