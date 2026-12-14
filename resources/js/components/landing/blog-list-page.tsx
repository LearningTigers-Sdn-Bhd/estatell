import { ArrowUpRight } from 'lucide-react';
import { formatBusinessDay } from '@/lib/business-date';
import { show } from '@/routes/blog';
import { BrandGrid } from './brand-grid';
import { Closing } from './closing';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { Container, HeaderPhoto } from './ui';

const description =
    'Guides and news from Estatell for independent and boutique hotels: running the front desk, selling direct and working with OTAs.';

function schemaNodes(
    siteUrl: string,
    posts: App.Data.Platform.BlogPostCardData[],
) {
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

export function BlogListPage({
    posts,
}: {
    posts: App.Data.Platform.BlogPostCardData[];
}) {
    const siteUrl = useSiteUrl();

    return (
        <>
            <PageMeta
                title="Blog"
                description={description}
                path="/blog"
                nodes={schemaNodes(siteUrl, posts)}
            />
            <Navbar />
            <main id="top" tabIndex={-1}>
                <header className="dark relative isolate overflow-hidden bg-background pt-[calc(7rem+env(safe-area-inset-top))] pb-10 text-foreground sm:pt-40 sm:pb-20">
                    <HeaderPhoto src="/images/landing/blog-header.webp" />
                    <Container>
                        <p className="text-xs font-medium tracking-widest text-chart-1 uppercase">
                            Estatell Blog
                        </p>
                        <h1 className="mt-4 max-w-4xl text-4xl leading-none font-medium tracking-tighter text-balance sm:mt-5 sm:text-7xl">
                            Notes on running a hotel
                        </h1>
                        <p className="mt-6 max-w-2xl text-base leading-relaxed text-foreground/75 sm:text-lg">
                            {description}
                        </p>
                    </Container>
                </header>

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
