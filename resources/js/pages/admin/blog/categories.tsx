import { Form, Head } from '@inertiajs/react';
import { Ellipsis, Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { BlogCategoryDialog } from '@/components/pms/blog/blog-category-dialog';
import { blogTabs } from '@/components/pms/blog/blog-tabs';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes/admin';
import { index } from '@/routes/admin/blog';
import { destroy } from '@/routes/admin/blog/categories';

type Category = App.Data.Platform.AdminBlogCategoryData;

/**
 * Admin › Blog › Categories. Every category loads once, by name. A post has one category or none. A category in use
 * cannot be deleted.
 */
export default function BlogCategories({
    categories,
}: {
    categories: Category[];
}) {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState<Category | null>(null);
    const [deleting, setDeleting] = useState<Category | null>(null);

    return (
        <>
            <Head title="Blog categories" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Blog"
                    description="Written by the Estatell Team."
                    actions={
                        <Button onClick={() => setAdding(true)}>
                            <Plus data-icon="inline-start" />
                            New category
                        </Button>
                    }
                />

                <TabLinks
                    activeTab="categories"
                    tabs={blogTabs()}
                    panelWidth="full"
                    className="gap-4"
                    panelClassName="flex flex-col gap-4"
                >
                    <div className="overflow-hidden rounded-lg border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Category</TableHead>
                                    <TableHead>URL</TableHead>
                                    <TableHead>Posts</TableHead>
                                    <TableHead>
                                        <span className="sr-only">Actions</span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {categories.length === 0 && (
                                    <TableRow className="hover:bg-transparent">
                                        <TableCell colSpan={4}>
                                            <EmptyState
                                                icon={Tags}
                                                title="No categories yet"
                                                description="Add one to group posts on the blog."
                                                action={
                                                    <Button
                                                        variant="outline"
                                                        onClick={() =>
                                                            setAdding(true)
                                                        }
                                                    >
                                                        New category
                                                    </Button>
                                                }
                                            />
                                        </TableCell>
                                    </TableRow>
                                )}
                                {categories.map((category) => (
                                    <TableRow key={category.id}>
                                        <TableCell className="max-w-96">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setEditing(category)
                                                }
                                                className="flex min-w-0 flex-col rounded-sm text-left outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                            >
                                                <span className="truncate font-medium">
                                                    {category.name}
                                                </span>
                                                {category.description && (
                                                    <span className="truncate text-xs text-muted-foreground">
                                                        {category.description}
                                                    </span>
                                                )}
                                            </button>
                                        </TableCell>
                                        <TableCell className="text-muted-foreground">
                                            /blog/category/{category.slug}
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {category.postsCount}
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
                                                    aria-label={`Actions for ${category.name}`}
                                                >
                                                    <Ellipsis />
                                                </DropdownMenuTrigger>
                                                <DropdownMenuContent
                                                    align="end"
                                                    className="w-auto min-w-48"
                                                >
                                                    <DropdownMenuItem
                                                        onClick={() =>
                                                            setEditing(category)
                                                        }
                                                    >
                                                        <Pencil />
                                                        Edit
                                                    </DropdownMenuItem>
                                                    <DropdownMenuSeparator />
                                                    <DropdownMenuItem
                                                        variant="destructive"
                                                        disabled={
                                                            category.postsCount >
                                                            0
                                                        }
                                                        onClick={() =>
                                                            setDeleting(
                                                                category,
                                                            )
                                                        }
                                                    >
                                                        <Trash2 />
                                                        {category.postsCount > 0
                                                            ? 'Delete (move its posts first)'
                                                            : 'Delete'}
                                                    </DropdownMenuItem>
                                                </DropdownMenuContent>
                                            </DropdownMenu>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                </TabLinks>
            </div>

            <BlogCategoryDialog open={adding} onOpenChange={setAdding} />
            {editing && (
                <BlogCategoryDialog
                    category={editing}
                    open
                    onOpenChange={(open) => !open && setEditing(null)}
                />
            )}

            <AlertDialog
                open={deleting !== null}
                onOpenChange={(open) => !open && setDeleting(null)}
            >
                {deleting && (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Delete {deleting.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                No post uses this category. Its page on the blog
                                goes away. This cannot be undone.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <Form
                            {...destroy.form(deleting.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setDeleting(null)}
                            disableWhileProcessing
                        >
                            {({ processing }) => (
                                <AlertDialogFooter>
                                    <AlertDialogCancel disabled={processing}>
                                        Cancel
                                    </AlertDialogCancel>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        Delete category
                                    </Button>
                                </AlertDialogFooter>
                            )}
                        </Form>
                    </AlertDialogContent>
                )}
            </AlertDialog>
        </>
    );
}

BlogCategories.layout = {
    breadcrumbs: withTabCrumb(
        [
            { title: 'Admin', href: dashboard() },
            { title: 'Blog', href: index() },
        ],
        blogTabs(),
        'categories',
    ),
};
