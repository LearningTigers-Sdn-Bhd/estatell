import { Head, Link, router } from '@inertiajs/react';
import {
    Ellipsis,
    EyeOff,
    Newspaper,
    Pencil,
    Plus,
    Send,
    Trash2,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { DeleteBlogPostDialog } from '@/components/pms/blog/delete-blog-post-dialog';
import { NewBlogPostDialog } from '@/components/pms/blog/new-blog-post-dialog';
import { EmptyState } from '@/components/pms/empty-state';
import { FilterBar } from '@/components/pms/filter-bar';
import { PageHeader } from '@/components/pms/page-header';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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

/**
 * Admin › Blog. Every post loads once; search filters in the browser. A row opens the editor; its ⋯ menu also
 * publishes, moves back to draft and deletes.
 */
export default function BlogIndex({ posts }: { posts: Post[] }) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<Post | null>(null);
    const [search, setSearch] = useState('');

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();

        return posts.filter(
            (post) =>
                term === '' ||
                post.title.toLowerCase().includes(term) ||
                post.slug.includes(term),
        );
    }, [posts, search]);

    const publishedCount = posts.filter(
        (post) => post.status.value === 'published',
    ).length;

    return (
        <>
            <Head title="Blog" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Blog"
                    description={`${posts.length} posts, ${publishedCount} published. Written by the Estatell Team.`}
                    actions={
                        <Button onClick={() => setAdding(true)}>
                            <Plus data-icon="inline-start" />
                            New post
                        </Button>
                    }
                />

                {posts.length === 0 ? (
                    <EmptyState
                        icon={Newspaper}
                        title="No posts yet"
                        action={
                            <Button
                                variant="outline"
                                onClick={() => setAdding(true)}
                            >
                                New post
                            </Button>
                        }
                    />
                ) : (
                    <>
                        <FilterBar
                            search={search}
                            onSearchChange={setSearch}
                            searchPlaceholder="Search by title or URL"
                        />
                        <div className="overflow-hidden rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Post</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Published</TableHead>
                                        <TableHead>Last changed</TableHead>
                                        <TableHead>
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {visible.map((post) => (
                                        <TableRow key={post.id}>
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
                                            <TableCell>
                                                <StatusBadge
                                                    status={post.status}
                                                />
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
                                                        {post.status.value ===
                                                        'published' ? (
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    router.post(
                                                                        unpublish.url(
                                                                            post.id,
                                                                        ),
                                                                        {},
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <EyeOff />
                                                                Move to draft
                                                            </DropdownMenuItem>
                                                        ) : (
                                                            <DropdownMenuItem
                                                                onClick={() =>
                                                                    router.post(
                                                                        publish.url(
                                                                            post.id,
                                                                        ),
                                                                        {},
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Send />
                                                                Publish
                                                            </DropdownMenuItem>
                                                        )}
                                                        <DropdownMenuSeparator />
                                                        <DropdownMenuItem
                                                            variant="destructive"
                                                            onClick={() =>
                                                                setDeleting(
                                                                    post,
                                                                )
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
                                    {visible.length === 0 && (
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
                )}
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
