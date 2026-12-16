import { Form, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    ChevronRight,
    Copy,
    Ellipsis,
    MessageCircleQuestion,
    MessagesSquare,
    Pencil,
    Play,
    Plus,
    Trash2,
} from 'lucide-react';
import { Fragment, useMemo, useState } from 'react';
import {
    countResults,
    foldedAtFirst,
    groupCases,
} from '@/components/pms/ai-templates/ai-test-case-groups';
import { AiTestChatSheet } from '@/components/pms/ai-templates/ai-test-chat-sheet';
import { AiTestResultBadge } from '@/components/pms/ai-templates/ai-test-result-badge';
import { AiTestRunBar } from '@/components/pms/ai-templates/ai-test-run-bar';
import { useStartTestRun } from '@/components/pms/ai-templates/use-start-test-run';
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

/** "· 1 failed", "· 2 to run again", "· 4 passed", "· running" or "· not run yet", after the number of cases. */
function GroupResult({ rows }: { rows: Row[] }) {
    const counts = countResults(rows);

    if (counts.open > 0) {
        return <>{' · running'}</>;
    }

    if (counts.failed > 0) {
        return (
            <>
                {' · '}
                <span className="text-destructive">{counts.failed} failed</span>
            </>
        );
    }

    if (counts.outdated > 0) {
        return <>{` · ${counts.outdated} to run again`}</>;
    }

    return (
        <>
            {counts.passed > 0
                ? ` · ${counts.passed} passed`
                : ' · not run yet'}
        </>
    );
}

/**
 * The saved test cases under a row per group, with their last result, the run buttons, search and the ⋯ menu. A group
 * where every case passed starts folded, and a search opens them all. See docs/design-system/08-data-loading-and-grids.md#grouped-table.
 */
export function AiTestCaseTable({
    template,
}: {
    template: App.Data.AiAssistant.AiTemplateTestsData;
}) {
    const { id: templateId, cases, run, hasKey } = template;
    const [search, setSearch] = useState('');
    const [folded, setFolded] = useState(() => foldedAtFirst(cases));
    const { start, starting } = useStartTestRun(templateId);
    const cannotRun = starting || !hasKey || (run?.isRunning ?? false);
    const [viewing, setViewing] = useState<number | null>(null);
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
            <AiTestRunBar
                run={run}
                counts={countResults(cases)}
                hasKey={hasKey}
                starting={starting}
                onRun={start}
                action={newCase}
            />
            <FilterBar
                search={search}
                onSearchChange={setSearch}
                searchPlaceholder="Search cases"
            />

            <div className="shrink-0 overflow-hidden rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Case</TableHead>
                            <TableHead>Where</TableHead>
                            <TableHead>Last result</TableHead>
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
                                        <TableCell colSpan={4} className="p-0">
                                            <div className="flex items-center pr-2">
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
                                                    className="flex min-w-0 flex-1 items-center gap-2 p-2 text-left font-medium"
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
                                                        {group.shown.length ===
                                                        1
                                                            ? '1 case'
                                                            : `${group.shown.length} cases`}
                                                        <GroupResult
                                                            rows={group.shown}
                                                        />
                                                    </span>
                                                </button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Run the group ${group.name}`}
                                                    title="Run this group"
                                                    disabled={cannotRun}
                                                    focusableWhenDisabled
                                                    onClick={() =>
                                                        start({
                                                            group: group.name,
                                                        })
                                                    }
                                                >
                                                    <Play />
                                                </Button>
                                            </div>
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
                                                        {row.result?.reason &&
                                                            !row.result
                                                                .isOutdated && (
                                                                <p className="text-sm break-words text-muted-foreground">
                                                                    {
                                                                        row
                                                                            .result
                                                                            .reason
                                                                    }
                                                                </p>
                                                            )}
                                                    </TableCell>
                                                    <TableCell>
                                                        {row.place}
                                                    </TableCell>
                                                    <TableCell>
                                                        {row.result ? (
                                                            <AiTestResultBadge
                                                                result={
                                                                    row.result
                                                                }
                                                            />
                                                        ) : (
                                                            <span className="text-muted-foreground">
                                                                Not run yet
                                                            </span>
                                                        )}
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
                                                                    disabled={
                                                                        !row.result ||
                                                                        row
                                                                            .result
                                                                            .isOpen
                                                                    }
                                                                    onClick={() =>
                                                                        setViewing(
                                                                            row.id,
                                                                        )
                                                                    }
                                                                >
                                                                    <MessagesSquare />
                                                                    View chat
                                                                </DropdownMenuItem>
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
                                <TableCell colSpan={4}>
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

            <AiTestChatSheet
                templateId={templateId}
                caseId={viewing}
                onClose={() => setViewing(null)}
                showEdit
            />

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
