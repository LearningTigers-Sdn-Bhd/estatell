import { Link } from '@inertiajs/react';
import { category as categoryRoute, index, show } from '@/routes/blog';
import { BlogPostCard } from './blog-post-card';
import { Closing } from './closing';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { Container, HeaderPhoto } from './ui';

const description =
    'Guides and news from Estatell for independent and boutique hotels: running the front desk, selling direct and working with OTAs.';

type Category = App.Data.Platform.BlogCategoryPageData;

function schemaNodes(
    siteUrl: string,
    posts: App.Data.Platform.BlogPostCardData[],
    category: Category | null,
) {
    if (category) {
        const url = `${siteUrl}${categoryRoute.url(category.slug)}`;

        return [
            {
                '@type': 'CollectionPage',
                name: category.name,
                description: category.description,
                url,
                isPartOf: { '@id': `${siteUrl}/blog#blog` },
                hasPart: posts.map((post) => ({
                    '@type': 'BlogPosting',
                    headline: post.title,
                    url: `${siteUrl}${show.url(post.slug)}`,
                    datePublished: post.publishedOn,
                })),
            },
            {
                '@type': 'BreadcrumbList',
                itemListElement: [
                    {
                        '@type': 'ListItem',
                        position: 1,
                        name: 'Estatell',
                        item: siteUrl,
                    },
                    {
                        '@type': 'ListItem',
                        position: 2,
                        name: 'Blog',
                        item: `${siteUrl}/blog`,
                    },
                    {
                        '@type': 'ListItem',
                        position: 3,
                        name: category.name,
                        item: url,
                    },
                ],
            },
        ];
    }

    return [
        {
            '@type': 'Blog',
            '@id': `${siteUrl}/blog#blog`,
            name: 'Estatell Blog',
            url: `${siteUrl}/blog`,
            publisher: { '@id': `${siteUrl}/#organization` },
            blogPost: posts.map((post) => ({
                '@type': 'BlogPosting',
                headline: post.title,
                url: `${siteUrl}${show.url(post.slug)}`,
                datePublished: post.publishedOn,
            })),
        },
    ];
}

/**
 * The category pills under the header. Each is a link to its own page, so search engines can reach every category. Only
 * categories with a published post come from the server; with none, there is no toolbar.
 */
function CategoryPills({
    categories,
    active,
}: {
    categories: App.Data.Platform.BlogCategoryLinkData[];
    active: string | null;
}) {
    if (categories.length === 0) {
        return null;
    }

    const pill = (current: boolean) =>
        `inline-flex min-h-11 items-center rounded-full border px-4 text-sm font-medium whitespace-nowrap transition-colors focus-visible:outline-ring motion-reduce:transition-none ${
            current
                ? 'border-primary bg-primary/10 text-primary dark:border-chart-1 dark:bg-chart-1/10 dark:text-chart-1'
                : 'border-border text-foreground/70 hover:bg-muted hover:text-foreground'
        }`;

    return (
        <nav aria-label="Blog categories" className="border-b border-border">
            <Container>
                <ul className="-mx-5 flex gap-2 overflow-x-auto px-5 py-4 sm:mx-0 sm:flex-wrap sm:px-0">
                    <li>
                        <Link
                            href={index()}
                            className={pill(active === null)}
                            aria-current={active === null ? 'page' : undefined}
                        >
                            All
                        </Link>
                    </li>
                    {categories.map((category) => (
                        <li key={category.slug}>
                            <Link
                                href={categoryRoute(category.slug)}
                                className={pill(active === category.slug)}
                                aria-current={
                                    active === category.slug
                                        ? 'page'
                                        : undefined
                                }
                            >
                                {category.name}
                            </Link>
                        </li>
                    ))}
                </ul>
            </Container>
        </nav>
    );
}

/**
 * `/blog`, or `/blog/category/{slug}` when `category` is given: the same lobby photo header with the category's name as
 * the heading and its description under it.
 */
export function BlogListPage({
    posts,
    categories,
    category = null,
}: {
    posts: App.Data.Platform.BlogPostCardData[];
    categories: App.Data.Platform.BlogCategoryLinkData[];
    category?: Category | null;
}) {
    const siteUrl = useSiteUrl();

    return (
        <>
            <PageMeta
                title={category ? `${category.name} · Blog` : 'Blog'}
                description={category?.description ?? description}
                path={category ? categoryRoute.url(category.slug) : '/blog'}
                nodes={schemaNodes(siteUrl, posts, category)}
            />
            <Navbar />
            <main id="top" tabIndex={-1}>
                <header className="dark relative isolate overflow-hidden bg-background pt-[calc(7rem+env(safe-area-inset-top))] pb-10 text-foreground sm:pt-40 sm:pb-20">
                    <HeaderPhoto src="/images/landing/blog-header.webp" />
                    <Container>
                        <p className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                            {category ? (
                                <>
                                    <Link
                                        href={index()}
                                        className="transition-colors hover:text-foreground"
                                    >
                                        Estatell Blog
                                    </Link>
                                    <span aria-hidden="true"> › </span>
                                    {category.name}
                                </>
                            ) : (
                                'Estatell Blog'
                            )}
                        </p>
                        <h1 className="mt-4 max-w-4xl text-4xl leading-none font-medium tracking-tighter text-balance sm:mt-5 sm:text-7xl">
                            {category?.name ?? 'Notes on running a hotel'}
                        </h1>
                        <p className="mt-6 max-w-2xl text-base leading-relaxed text-foreground/75 sm:text-lg">
                            {category?.description ?? description}
                        </p>
                    </Container>
                </header>

                <CategoryPills
                    categories={categories}
                    active={category?.slug ?? null}
                />

                <Container className="py-12 sm:py-20">
                    {posts.length === 0 ? (
                        <p className="text-base text-foreground/70">
                            No posts yet. Check back soon.
                        </p>
                    ) : (
                        <ul className="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                            {posts.map((post) => (
                                <li key={post.slug}>
                                    <BlogPostCard post={post} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Container>

                <Closing />
            </main>
        </>
    );
}
