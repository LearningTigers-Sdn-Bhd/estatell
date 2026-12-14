import { Eye, ImageIcon } from 'lucide-react';
import { PanelHeading } from '@/components/pms/panel-heading';
import { Separator } from '@/components/ui/separator';
import { formatBusinessDay } from '@/lib/business-date';
import { cn } from '@/lib/utils';

export type BlogPostPreviewValues = {
    title: string;
    excerpt: string;
    slug: string;
    seoTitle: string;
    seoDescription: string;
    /** Rendered by the server from the Markdown, so it matches the public page. */
    bodyHtml: string;
};

/**
 * The editor's Preview rail: a lite copy of the public post page, then how the post shows in search results. Empty
 * search fields fall back to the title and the excerpt, as on the public page. Every part has a fixed size (a 16:9 cover
 * frame, two lines for the title and the excerpt, a 20rem text box that scrolls inside), so typing, a new cover or new
 * text never moves the rail.
 */
export function BlogPostPreview({
    values,
    coverUrl,
    publishedAt,
    blogUrl,
    loading = false,
}: {
    values: BlogPostPreviewValues;
    coverUrl: string | null;
    /** `Y-m-d H:i`, or null while the post was never published. */
    publishedAt: string | null;
    /** The public blog address, for example `https://estatell.com/blog`. */
    blogUrl: string;
    /** True while the text shown is older than the text being typed. */
    loading?: boolean;
}) {
    const date = publishedAt
        ? formatBusinessDay(publishedAt.slice(0, 10))
        : 'Not published yet';
    const address = `${blogUrl.replace(/^https?:\/\//, '').replaceAll('/', ' › ')} › ${values.slug}`;

    return (
        <section className="flex flex-col gap-4">
            <PanelHeading
                icon={Eye}
                title="Preview"
                description="How readers see the post, with your unsaved changes."
            />
            <div className="flex flex-col gap-5 pb-2">
                <article className="overflow-hidden rounded-lg border bg-background">
                    <div className="relative aspect-video bg-muted">
                        {coverUrl ? (
                            <img
                                src={coverUrl}
                                alt=""
                                className="absolute inset-0 size-full object-cover"
                            />
                        ) : (
                            <div className="absolute inset-0 flex flex-col items-center justify-center gap-2 text-sm text-muted-foreground">
                                <ImageIcon className="size-5" />
                                No cover image
                            </div>
                        )}
                    </div>
                    <div className="flex flex-col gap-3 p-4">
                        <p className="text-xs text-muted-foreground">
                            Estatell Team · {date}
                        </p>
                        <h2 className="line-clamp-2 min-h-[2lh] text-xl font-semibold tracking-tight">
                            {values.title || 'Untitled post'}
                        </h2>
                        <p className="line-clamp-2 min-h-[2lh] text-sm text-muted-foreground">
                            {values.excerpt}
                        </p>
                        <Separator />
                        <div className="h-80 overflow-y-auto">
                            {values.bodyHtml ? (
                                <div
                                    className={cn(
                                        'typeset typeset-blog transition-opacity',
                                        loading && 'opacity-60',
                                    )}
                                    // The server renders this from Markdown with raw HTML stripped and unsafe links dropped.
                                    dangerouslySetInnerHTML={{
                                        __html: values.bodyHtml,
                                    }}
                                />
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    No text yet.
                                </p>
                            )}
                        </div>
                    </div>
                </article>

                <div className="flex flex-col gap-2">
                    <h3 className="text-sm font-medium">In search results</h3>
                    <div className="flex flex-col gap-1 rounded-lg border bg-background p-4">
                        <p className="truncate text-xs text-muted-foreground">
                            {address}
                        </p>
                        <p className="line-clamp-1 font-medium">
                            {values.seoTitle || values.title}
                        </p>
                        <p className="line-clamp-2 min-h-[2lh] text-sm text-muted-foreground">
                            {values.seoDescription || values.excerpt}
                        </p>
                    </div>
                </div>
            </div>
        </section>
    );
}
