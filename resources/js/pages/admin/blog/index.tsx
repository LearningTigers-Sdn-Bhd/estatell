import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarCheck,
    Ellipsis,
    FilePen,
    Globe,
    Newspaper,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from 'cn';
import { useMemo, useState } from 'react';
import type { ReactNode } from 'react';
import { DeleteBlogPostDialog } from '@/components/pms/blog/delete-blog-post-dialog';
import { NewBlogPostDialog } from '@/components/pms/blog/new-blog-post-dialog';
import { EmptyState } from '@/components/pms/empty-state';
import { FilterBar } from '@/components/pms/filter-bar';
import { PageHeader } from '@/components/pms/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes/admin';
import { edit, index, publish, unpublish } from '@/routes/admin/blog';

type Post = App.Data.Platform.AdminBlogPostRowData;

/** One stat in the strip, drawn like a dashboard tile but with a plain title. */
function StatTile({
    title,
    icon: Icon,
    tone = 'neutral',
    children,
}: {
    title: string;
    icon: LucideIcon;
    tone?: 'neutral' | 'primary' | 'soft-primary';
    children: ReactNode;
}) {
    return (
        <Card size="sm" className="h-full min-w-0">
            <CardHeader>
                <CardTitle className="flex items-center gap-2">
                    <span
                        aria-hidden
                        className={cn(
                            'flex size-8 shrink-0 items-center justify-center rounded-lg',
                            {
                                'bg-muted text-muted-foreground':
                                    tone === 'neutral',
                                'bg-primary/10 text-primary':
                                    tone === 'primary',
                                'bg-primary/5 text-primary':
                                    tone === 'soft-primary',
                            },
                        )}
                    >
                        <Icon className="size-5" />
                    </span>
                    {title}
                </CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-1">
                {children}
            </CardContent>
        </Card>
    );
}

/**
 * Admin › Blog. Every post loads once; search filters in the browser. A row opens the editor; its ⋯ menu also
 * publishes, moves back to draft and deletes.
 */
export default function BlogIndex({ posts }: { posts: Post[] }) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<Post | null>(null);
    const [search, setSearch] = useState('');
    const [togglingIds, setTogglingIds] = useState<Set<number>>(new Set());

    /** Publishes or moves a post back to draft. The switch follows the server, so a refused publish stays off. */
    const togglePublished = (post: Post, published: boolean) => {
        setTogglingIds((ids) => new Set(ids).add(post.id));
        router.post(
            (published ? publish : unpublish).url(post.id),
            {},
            {
                preserveScroll: true,
                onFinish: () =>
                    setTogglingIds((ids) => {
                        const next = new Set(ids);
                        next.delete(post.id);

                        return next;
                    }),
            },
        );
    };

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();

        return posts.filter(
            (post) =>
                term === '' ||
                post.title.toLowerCase().includes(term) ||
                post.slug.includes(term),
        );
    }, [posts, search]);

    const published = posts.filter((post) => post.status.value === 'published');
    const latestPublished = published.reduce<Post | null>(
        (latest, post) =>
            latest === null ||
            (post.publishedAt ?? '') > (latest.publishedAt ?? '')
                ? post
                : latest,
        null,
    );

    return (
        <>
            <Head title="Blog" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Blog"
                    description="Written by the Estatell Team."
                    actions={
                        <Button onClick={() => setAdding(true)}>
                            <Plus data-icon="inline-start" />
                            New post
                        </Button>
                    }
                />

                <>
                    <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                        <StatTile title="All posts" icon={Newspaper}>
                            <p className="font-heading text-2xl font-semibold tabular-nums">
                                {posts.length}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Drafts and published
                            </p>
                        </StatTile>
                        <StatTile title="Published" icon={Globe} tone="primary">
                            <p className="font-heading text-2xl font-semibold tabular-nums">
                                {published.length}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Live on the public blog
                            </p>
                        </StatTile>
                        <StatTile title="Drafts" icon={FilePen}>
                            <p className="font-heading text-2xl font-semibold tabular-nums">
                                {posts.length - published.length}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Not public yet
                            </p>
                        </StatTile>
                        <StatTile
                            title="Last published"
                            icon={CalendarCheck}
                            tone="soft-primary"
                        >
                            <p className="font-heading text-2xl font-semibold tabular-nums">
                                {latestPublished?.publishedAt ?? 'Not yet'}
                            </p>
                            <p className="line-clamp-1 text-sm text-muted-foreground">
                                {latestPublished?.title ?? 'No post is live'}
                            </p>
                        </StatTile>
                    </div>
                    {posts.length > 0 && (
                        <FilterBar
                            search={search}
                            onSearchChange={setSearch}
                            searchPlaceholder="Search by title or URL"
                        />
                    )}
                    <div className="overflow-hidden rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead className="w-28">
                                        Published
                                    </TableHead>
                                    <TableHead>Post</TableHead>
                                    <TableHead>Published on</TableHead>
                                    <TableHead>Last changed</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {posts.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={5}>
                                            <EmptyState
                                                icon={Newspaper}
                                                title="No posts yet"
                                                action={
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            setAdding(true)
                                                        }
                                                    >
                                                        New post
                                                    </Button>
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                )}
                                {visible.map((post) => (
                                    <TableRow key={post.id}>
                                        <TableCell>
                                            <Switch
                                                size="sm"
                                                checked={
                                                    post.status.value ===
                                                    'published'
                                                }
                                                disabled={togglingIds.has(
                                                    post.id,
                                                )}
                                                aria-label={`${post.status.value === 'published' ? 'Move to draft' : 'Publish'}: ${post.title}`}
                                                onCheckedChange={(published) =>
                                                    togglePublished(
                                                        post,
                                                        published,
                                                    )
                                                }
                                            />
                                        </TableCell>
                                        <TableCell className="max-w-96">
                                            <Link
                                                href={edit(post.id)}
                                                className="flex min-w-0 flex-col rounded-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                <span className="truncate font-medium">
                                                    {post.title}
                                                </span>
                                                <span className="truncate text-xs text-muted-foreground">
                                                    /blog/{post.slug}
                                                </span>
                                            </Link>
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {post.publishedAt ?? (
                                                <span className="text-muted-foreground">
                                                    Not yet
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {post.updatedAt}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            <DropdownMenu>
                                                <DropdownMenuTrigger
                                                    render={
                                                        <Button
                                                            variant="ghost"
                                                            size="icon-sm"
                                                        />
                                                    }
                                                    aria-label={`Actions for ${post.title}`}
                                                >
                                                    <Ellipsis />
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                    className="w-48"
                                                >
                                                    <DropdownMenuItem
                                                        render={
                                                            <Link
                                                                href={edit(
                                                                    post.id,
                                                                )}
                                                            />
                                                        }
                                                    >
                                                        <Pencil />
                                                        Edit
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        onClick={() =>
                                                            setDeleting(post)
                                                        }
                                                    >
                                                        <Trash2 />
                                                        Delete
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                                {posts.length > 0 && visible.length === 0 && (
                                    <TableRow>
                                        <TableCell
                                            colSpan={5}
                                            className="py-8 text-center text-muted-foreground"
                                        >
                                            No posts match “{search}”.
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>
                    </div>
                </>
            </div>

            <NewBlogPostDialog open={adding} onOpenChange={setAdding} />
            <DeleteBlogPostDialog
                post={
                    deleting && {
                        id: deleting.id,
                        title: deleting.title,
                        published: deleting.status.value === 'published',
                    }
                }
                onOpenChange={(open) => !open && setDeleting(null)}
            />
        </>
    );
}

BlogIndex.layout = {
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'Blog', href: index() },
    ],
};
