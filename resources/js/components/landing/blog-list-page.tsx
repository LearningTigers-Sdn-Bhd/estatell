import { ArrowUpRight, ImageIcon } from 'lucide-react';
import { formatBusinessDay } from '@/lib/business-date';
import { show } from '@/routes/blog';
import { Closing } from './closing';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { Container } from './ui';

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
                <header className="dark bg-background pt-[calc(7rem+env(safe-area-inset-top))] pb-10 text-foreground sm:pt-40 sm:pb-20">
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
                                                <ImageIcon
                                                    className="absolute inset-0 m-auto size-6 text-foreground/40"
                                                    aria-hidden="true"
                                                />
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
                                        <h2 className="flex items-start justify-between gap-4 text-2xl leading-tight font-medium tracking-tight text-balance transition-colors group-hover:text-primary">
                                            {post.title}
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
