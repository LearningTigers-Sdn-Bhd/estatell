import { ArrowUpRight } from 'lucide-react';
import { show } from '@/routes/blog';
import { BrandGrid } from './brand-grid';
import { formatPostDate } from './ui';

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
                <p className="line-clamp-3 text-[8cqw] leading-tight font-medium tracking-tighter text-balance">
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
 * A post as a card: the blog list, and Keep reading under a post. `compact` is for Keep reading: an `h3` under the
 * section's own heading, and no excerpt.
 */
export function BlogPostCard({
    post,
    compact = false,
}: {
    post: App.Data.Platform.BlogPostCardData;
    compact?: boolean;
}) {
    const Heading = compact ? 'h3' : 'h2';

    return (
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
            <p className="flex items-baseline justify-between gap-4 text-xs">
                <span className="font-semibold tracking-widest text-primary uppercase dark:text-chart-1">
                    {post.category?.name}
                </span>
                <time
                    dateTime={post.publishedOn}
                    className="shrink-0 text-foreground/60 tabular-nums"
                >
                    {formatPostDate(post.publishedOn)}
                </time>
            </p>
            <Heading
                className={`flex items-start justify-between gap-4 leading-tight font-medium tracking-tight text-balance ${compact ? 'text-xl' : 'text-2xl'}`}
            >
                <span className="underline decoration-transparent decoration-1 underline-offset-4 transition-colors duration-300 group-hover:decoration-current motion-reduce:transition-none">
                    {post.title}
                </span>
                <ArrowUpRight
                    className="mt-1 size-5 shrink-0 transition-transform duration-300 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </Heading>
            {!compact && (
                <p className="line-clamp-3 text-base leading-relaxed text-foreground/70">
                    {post.excerpt}
                </p>
            )}
        </a>
    );
}
