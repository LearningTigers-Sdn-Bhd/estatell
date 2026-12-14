import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import { formatBusinessDay } from '@/lib/business-date';
import { category as categoryRoute, index, show } from '@/routes/blog';
import { BrandGrid } from './brand-grid';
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
 * Stands in for a missing cover: the title on brand green over a faint grid that fades out from a soft accent glow in
 * the top right corner. On hover the background zooms like a cover photo does; the text stays still. Hidden from screen
 * readers, because the card heading says the same.
 */
function CoverTile({ title }: { title: string }) {
    return (
        <div
            aria-hidden="true"
            className="dark [container-type:inline-size] absolute inset-0 overflow-hidden bg-brand-forest text-foreground"
        >
            <BrandGrid className="transition-transform duration-500 ease-out group-hover:scale-105 motion-reduce:transition-none" />
            <div className="relative flex h-full flex-col justify-between p-5 sm:p-6">
                <p className="line-clamp-3 text-[8cqw] leading-none font-medium tracking-tighter text-balance">
                    {title}
                </p>
                <p className="self-end font-archivo-black text-sm font-normal tracking-tighter text-foreground/75">
                    Estatell
                </p>
            </div>
        </div>
    );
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
                ? 'border-foreground bg-foreground text-background'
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
                                    <a
                                        href={show.url(post.slug)}
                                        className="group flex flex-col gap-4 rounded-2xl focus-visible:outline-ring"
                                    >
                                        <div className="relative aspect-video overflow-hidden rounded-2xl bg-muted">
                                            {post.coverUrl ? (
                                                <img
                                                    src={post.coverUrl}
                                                    alt=""
                                                    width={1600}
                                                    height={900}
                                                    loading="lazy"
                                                    className="absolute inset-0 size-full object-cover transition-transform duration-300 group-hover:scale-105 motion-reduce:transition-none"
                                                />
                                            ) : (
                                                <CoverTile title={post.title} />
                                            )}
                                        </div>
                                        <p className="text-sm text-foreground/70">
                                            {post.category && (
                                                <span className="font-medium tracking-wider text-chart-1 uppercase">
                                                    {post.category.name} ·{' '}
                                                </span>
                                            )}
                                            Estatell Team ·{' '}
                                            <time dateTime={post.publishedOn}>
                                                {formatBusinessDay(
                                                    post.publishedOn,
                                                )}
                                            </time>
                                        </p>
                                        <h2 className="flex items-start justify-between gap-4 text-2xl leading-tight font-medium tracking-tight text-balance">
                                            <span className="underline decoration-transparent decoration-1 underline-offset-4 transition-colors duration-300 group-hover:decoration-current motion-reduce:transition-none">
                                                {post.title}
                                            </span>
                                            <ArrowUpRight
                                                className="mt-1 size-5 shrink-0 transition-transform duration-300 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 motion-reduce:transition-none"
                                                aria-hidden="true"
                                            />
                                        </h2>
                                        <p className="line-clamp-3 text-base leading-relaxed text-foreground/70">
                                            {post.excerpt}
                                        </p>
                                    </a>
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
