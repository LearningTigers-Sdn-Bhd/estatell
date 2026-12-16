import { Form, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    Copy,
    Ellipsis,
    MessageCircleQuestion,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import { groupCases } from '@/components/pms/ai-templates/ai-test-case-groups';
import { EmptyState } from '@/components/pms/empty-state';
import { FilterBar } from '@/components/pms/filter-bar';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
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
import { cn } from '@/lib/utils';
import {
    create,
    destroy,
    duplicate,
    edit,
    move,
} from '@/routes/admin/ai-templates/tests';

type Row = App.Data.AiAssistant.AiTestCaseRowData;

/**
 * The saved test cases under a row per group, with search and the ⋯ menu. Every group starts open and a search opens
 * them all. See docs/design-system/08-data-loading-and-grids.md#grouped-table.
 */
export function AiTestCaseTable({
    templateId,
    cases,
}: {
    templateId: number;
    cases: Row[];
}) {
    const [search, setSearch] = useState('');
    const [folded, setFolded] = useState<string[]>([]);
    const [deleting, setDeleting] = useState<Row | null>(null);
    const [busy, setBusy] = useState(false);
    const groups = useMemo(() => groupCases(cases, search), [cases, search]);
    const searching = search.trim() !== '';
    const target = (row: Row) => ({ aiTemplate: templateId, testCase: row.id });
    const visit = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    const newCase = (
        <Link
            href={create(templateId)}
            className={buttonVariants({ variant: 'outline' })}
        >
            <Plus data-icon="inline-start" />
            New case
        </Link>
    );

    if (cases.length === 0) {
        return (
            <EmptyState
                icon={MessageCircleQuestion}
                title="No test cases yet"
                description="Chat with the AI as a guest, then choose Save as test case. Or start with an empty one."
                action={newCase}
            />
        );
    }

    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <FilterBar
                    search={search}
                    onSearchChange={setSearch}
                    searchPlaceholder="Search cases"
                />
                {newCase}
            </div>

            <div className="shrink-0 overflow-hidden rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Case</TableHead>
                            <TableHead>Where</TableHead>
                            <TableHead className="w-px">
                                <span className="sr-only">Actions</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {groups.map((group) => {
                            const open =
                                searching || !folded.includes(group.name);

                            return (
                                <Fragment key={group.name}>
                                    <TableRow className="bg-muted hover:bg-muted">
                                        <TableCell colSpan={3} className="p-0">
                                            <button
                                                type="button"
                                                aria-expanded={open}
                                                disabled={searching}
                                                onClick={() =>
                                                    setFolded((current) =>
                                                        open
                                                            ? [
                                                                  ...current,
                                                                  group.name,
                                                              ]
                                                            : current.filter(
                                                                  (name) =>
                                                                      name !==
                                                                      group.name,
                                                              ),
                                                    )
                                                }
                                                className="flex w-full items-center gap-2 p-2 text-left font-medium"
                                            >
                                                <ChevronRight
                                                    aria-hidden
                                                    className={cn(
                                                        'size-4 shrink-0 text-muted-foreground transition-transform',
                                                        open && 'rotate-90',
                                                    )}
                                                />
                                                <span className="min-w-0 truncate">
                                                    {group.name}
                                                </span>
                                                <span className="shrink-0 font-normal text-muted-foreground tabular-nums">
                                                    {group.shown.length === 1
                                                        ? '1 case'
                                                        : `${group.shown.length} cases`}
                                                </span>
                                            </button>
                                        </TableCell>
                                    </TableRow>
                                    {open &&
                                        group.shown.map((row) => {
                                            const at = group.all.indexOf(row);

                                            return (
                                                <TableRow key={row.id}>
                                                    <TableCell className="whitespace-normal">
                                                        <Link
                                                            href={edit(
                                                                target(row),
                                                            )}
                                                            className="font-medium hover:underline"
                                                        >
                                                            {row.name}
                                                        </Link>
                                                    </TableCell>
                                                    <TableCell>
                                                        {row.place}
                                                    </TableCell>
                                                    <TableCell>
                                                        <DropdownMenu>
                                                            <DropdownMenuTrigger
                                                                render={
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="icon-sm"
                                                                        aria-label={`Actions for ${row.name}`}
                                                                    />
                                                                }
                                                            >
                                                                <Ellipsis />
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent align="end">
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        router.visit(
                                                                            edit(
                                                                                target(
                                                                                    row,
                                                                                ),
                                                                            ),
                                                                        )
                                                                    }
                                                                >
                                                                    <Pencil />
                                                                    Edit
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    disabled={
                                                                        busy
                                                                    }
                                                                    onClick={() =>
                                                                        router.post(
                                                                            duplicate.url(
                                                                                target(
                                                                                    row,
                                                                                ),
                                                                            ),
                                                                            {},
                                                                            visit,
                                                                        )
                                                                    }
                                                                >
                                                                    <Copy />
                                                                    Duplicate
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    disabled={
                                                                        busy ||
                                                                        at === 0
                                                                    }
                                                                    onClick={() =>
                                                                        router.put(
                                                                            move.url(
                                                                                target(
                                                                                    row,
                                                                                ),
                                                                            ),
                                                                            {
                                                                                direction:
                                                                                    'up',
                                                                            },
                                                                            visit,
                                                                        )
                                                                    }
                                                                >
                                                                    <ArrowUp />
                                                                    Move up
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    disabled={
                                                                        busy ||
                                                                        at ===
                                                                            group
                                                                                .all
                                                                                .length -
                                                                                1
                                                                    }
                                                                    onClick={() =>
                                                                        router.put(
                                                                            move.url(
                                                                                target(
                                                                                    row,
                                                                                ),
                                                                            ),
                                                                            {
                                                                                direction:
                                                                                    'down',
                                                                            },
                                                                            visit,
                                                                        )
                                                                    }
                                                                >
                                                                    <ArrowDown />
                                                                    Move down
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    variant="destructive"
                                                                    onClick={() =>
                                                                        setDeleting(
                                                                            row,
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
                                            );
                                        })}
                                </Fragment>
                            );
                        })}
                        {groups.length === 0 && (
                            <TableRow className="hover:bg-transparent">
                                <TableCell colSpan={3}>
                                    <EmptyState
                                        icon={MessageCircleQuestion}
                                        title="No cases match your search"
                                    />
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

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
                                The case is deleted with its guest messages and
                                checks. You cannot undo this.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <Form
                            {...destroy.form(target(deleting))}
                            options={{
                                preserveScroll: true,
                                preserveState: true,
                            }}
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
                                        Delete case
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
