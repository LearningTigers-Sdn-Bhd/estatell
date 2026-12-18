import { Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { category as categoryRoute, index, show } from '@/routes/blog';
import { BlogPostCard } from './blog-post-card';
import { BrandGrid } from './brand-grid';
import { Closing } from './closing';
import { Navbar } from './navbar';
import { PageMeta, useSiteUrl } from './seo';
import { Container, formatPostDate, HeaderPhoto } from './ui';

function schemaNodes(
    post: App.Data.Platform.BlogPostPageData,
    siteUrl: string,
    url: string,
) {
    return [
        {
            '@type': 'BlogPosting',
            headline: post.title,
            description: post.searchDescription,
            url,
            mainEntityOfPage: url,
            datePublished: post.publishedAt,
            dateModified: post.updatedAt,
            ...(post.coverUrl ? { image: post.coverUrl } : {}),
            author: { '@id': `${siteUrl}/#organization` },
            publisher: { '@id': `${siteUrl}/#organization` },
            isPartOf: { '@id': `${siteUrl}/blog#blog` },
            ...(post.category ? { articleSection: post.category.name } : {}),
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
                    name: post.title,
                    item: url,
                },
            ],
        },
    ];
}

/** The `h2` and `h3` of the post, built on the server from the ids BlogMarkdown gives them. */
function Contents({ post }: { post: App.Data.Platform.BlogPostPageData }) {
    return (
        <ol className="border-t border-border">
            {post.headings.map((heading) => (
                <li key={heading.id} className="border-b border-border">
                    <a
                        href={`#${heading.id}`}
                        className={`flex min-h-11 items-center py-2 text-sm leading-relaxed transition-colors hover:text-primary motion-reduce:transition-none ${heading.level === 3 ? 'pl-4 text-foreground/70' : 'text-foreground'}`}
                    >
                        {heading.text}
                    </a>
                </li>
            ))}
        </ol>
    );
}

/** Up to three posts to read next, picked on the server. With none, there is no section. */
function KeepReading({
    posts,
}: {
    posts: App.Data.Platform.BlogPostCardData[];
}) {
    if (posts.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="keep-reading"
            className="border-t border-border py-12 sm:py-20"
        >
            <Container>
                <div className="flex items-center justify-between gap-4">
                    <h2
                        id="keep-reading"
                        className="text-3xl leading-none font-medium tracking-tighter sm:text-4xl"
                    >
                        Keep reading
                    </h2>
                    <Link
                        href={index()}
                        className="inline-flex min-h-11 shrink-0 items-center text-sm font-medium text-foreground/70 transition-colors hover:text-foreground motion-reduce:transition-none"
                    >
                        All posts
                    </Link>
                </div>
                <ul className="mt-8 grid gap-x-8 gap-y-12 sm:mt-10 md:grid-cols-3">
                    {posts.map((post) => (
                        <li key={post.slug}>
                            <BlogPostCard post={post} compact />
                        </li>
                    ))}
                </ul>
            </Container>
        </section>
    );
}

export function BlogPostPage({
    post,
    related,
}: {
    post: App.Data.Platform.BlogPostPageData;
    related: App.Data.Platform.BlogPostCardData[];
}) {
    const siteUrl = useSiteUrl();
    const path = show.url(post.slug);
    const hasContents = post.headings.length > 0;

    return (
        <>
            <PageMeta
                title={post.searchTitle}
                description={post.searchDescription}
                keywords={post.keywords}
                path={path}
                type="article"
                image={
                    post.coverUrl
                        ? { url: post.coverUrl, alt: post.title }
                        : undefined
                }
                nodes={schemaNodes(post, siteUrl, `${siteUrl}${path}`)}
            />
            <Navbar />
            <main id="top" tabIndex={-1}>
                <header
                    className={`dark relative isolate overflow-hidden pt-[calc(7rem+env(safe-area-inset-top))] pb-10 text-foreground sm:pt-40 sm:pb-16 ${post.coverUrl ? 'bg-background' : 'bg-brand-forest'}`}
                >
                    {post.coverUrl ? (
                        <HeaderPhoto src={post.coverUrl} />
                    ) : (
                        <BrandGrid size="lg" className="-z-10" />
                    )}
                    <Container>
                        <Link
                            href={index()}
                            className="inline-flex min-h-11 items-center gap-2 text-sm text-foreground/75 transition-colors hover:text-chart-1"
                        >
                            <ArrowLeft className="size-4" aria-hidden="true" />
                            All posts
                        </Link>
                        {post.category && (
                            <Link
                                href={categoryRoute(post.category.slug)}
                                className="ml-4 inline-flex min-h-11 items-center text-xs font-medium tracking-widest text-chart-1 uppercase transition-colors hover:text-foreground"
                            >
                                {post.category.name}
                            </Link>
                        )}
                        <h1 className="mt-6 max-w-4xl text-4xl leading-none font-medium tracking-tighter text-balance sm:mt-10 sm:text-6xl">
                            {post.title}
                        </h1>
                        <p className="mt-6 max-w-2xl text-base leading-relaxed text-foreground/75 sm:text-lg">
                            {post.excerpt}
                        </p>
                        <p className="mt-6 flex flex-wrap items-baseline gap-x-3 text-sm sm:mt-8">
                            <span className="font-medium">Estatell Team</span>
                            <time
                                dateTime={post.publishedAt}
                                className="text-foreground/60 tabular-nums"
                            >
                                {formatPostDate(post.publishedOn)}
                            </time>
                        </p>
                    </Container>
                </header>

                <Container
                    className={`grid gap-8 py-8 sm:gap-12 sm:py-16 ${hasContents ? 'lg:grid-cols-[240px_minmax(0,1fr)] lg:gap-16' : ''}`}
                >
                    {hasContents && (
                        <aside className="min-w-0">
                            <details className="rounded-xl border border-border px-4 lg:hidden">
                                <summary className="min-h-12 cursor-pointer py-3 text-sm font-medium text-foreground">
                                    On this page
                                </summary>
                                <nav aria-label="On this page" className="pb-3">
                                    <Contents post={post} />
                                </nav>
                            </details>
                            <nav
                                aria-label="On this page"
                                className="hidden lg:sticky lg:top-[calc(7rem+env(safe-area-inset-top))] lg:block lg:max-h-[calc(100dvh-8rem-env(safe-area-inset-top))] lg:overflow-y-auto lg:overscroll-contain lg:px-1"
                            >
                                <p className="mb-4 text-xs font-medium tracking-widest text-foreground/70 uppercase">
                                    On this page
                                </p>
                                <Contents post={post} />
                            </nav>
                        </aside>
                    )}

                    <article className="max-w-[80ch] min-w-0">
                        <div
                            className="typeset typeset-blog [&_:is(h2,h3)]:scroll-mt-28"
                            // The server renders this from Markdown with raw HTML stripped and unsafe links dropped.
                            dangerouslySetInnerHTML={{ __html: post.bodyHtml }}
                        />
                    </article>
                </Container>

                <KeepReading posts={related} />

                <Closing />
            </main>
        </>
    );
}
