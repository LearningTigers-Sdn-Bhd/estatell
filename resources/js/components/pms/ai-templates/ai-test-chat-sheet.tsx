import { Link, useHttp } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import { Pencil } from 'lucide-react';
import { useEffect, useState } from 'react';
import { AiTestChatTurn } from '@/components/pms/ai-templates/ai-test-chat-turn';
import { groupTurns } from '@/components/pms/ai-templates/ai-test-chat-turns';
import { StatusBadge } from '@/components/pms/status-badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { chat as chatRoute, edit } from '@/routes/admin/ai-templates/tests';

type Chat = App.Data.AiAssistant.AiTestChatData;
type Run = App.Data.AiAssistant.AiTestChatRunData;

type State =
    | { status: 'loading' }
    | { status: 'ready'; chat: Chat }
    | { status: 'failed' };

function outcome(run: Run): string {
    if (run.passed === null) {
        return 'no answer';
    }

    return run.passed ? 'passed' : 'failed';
}

/**
 * View chat: each play of a test case's last run, with the guest messages, the tools, the replies and the checks. It
 * loads when it opens. See docs/35-ai-assistant/08-ai-templates-admin.md#view-chat.
 */
export function AiTestChatSheet({
    templateId,
    caseId,
    onClose,
    showEdit = false,
}: {
    templateId: number;
    /** The case to show. Null closes the panel. */
    caseId: number | null;
    onClose: () => void;
    /** Whether to link to the case page. */
    showEdit?: boolean;
}) {
    const http = useHttp<Record<string, never>, Chat>({});
    const [state, setState] = useState<State>({ status: 'loading' });
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        if (caseId === null) {
            return;
        }

        let current = true;

        setState({ status: 'loading' });
        // The url goes with each call: `useHttp` keeps the one from its first render.
        http.get(chatRoute.url({ aiTemplate: templateId, testCase: caseId }))
            .then((chat) => current && setState({ status: 'ready', chat }))
            .catch(() => current && setState({ status: 'failed' }));

        return () => {
            current = false;
        };
        // The request depends only on the case and the attempt.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [templateId, caseId, attempt]);

    const chat = state.status === 'ready' ? state.chat : null;

    return (
        <Sheet
            open={caseId !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <SheetContent className="gap-0 data-[side=right]:md:max-w-xl">
                <SheetHeader className="border-b">
                    <div className="flex items-center gap-2 pr-8">
                        <SheetTitle className="truncate">
                            {chat?.name ?? 'Test case'}
                        </SheetTitle>
                        {chat && <StatusBadge status={chat.result.badge} />}
                    </div>
                    <SheetDescription>
                        {chat
                            ? `${chat.place} · ran ${formatDistanceToNow(new Date(chat.ranAt), { addSuffix: true })}${chat.result.isOutdated ? ', before your last changes' : ''}`
                            : 'What the AI did on the last run.'}
                    </SheetDescription>
                    {showEdit && caseId !== null && (
                        <Link
                            href={edit({
                                aiTemplate: templateId,
                                testCase: caseId,
                            })}
                            className={buttonVariants({
                                variant: 'outline',
                                size: 'sm',
                                className: 'w-fit',
                            })}
                        >
                            <Pencil data-icon="inline-start" />
                            Edit case
                        </Link>
                    )}
                </SheetHeader>

                <div className="relative flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4">
                    {state.status === 'loading' && (
                        <div
                            role="status"
                            aria-label="Loading the chat"
                            className="flex flex-col gap-4"
                        >
                            <Skeleton className="h-10 w-2/3 self-end" />
                            <Skeleton className="h-20 w-4/5" />
                        </div>
                    )}
                    {state.status === 'failed' && (
                        <div role="alert" className="flex flex-col gap-3">
                            <p className="text-sm">
                                We could not load this chat. The case may be
                                running again.
                            </p>
                            <Button
                                variant="outline"
                                size="sm"
                                className="w-fit"
                                onClick={() => setAttempt(attempt + 1)}
                            >
                                Try again
                            </Button>
                        </div>
                    )}
                    {chat?.result.badge.value === 'could-not-run' && (
                        <p className="text-sm text-warning-text">
                            {chat.result.reason}
                        </p>
                    )}
                    {chat && chat.runs.length > 0 && (
                        <Tabs defaultValue={chat.runs[0].number}>
                            {chat.runs.length > 1 && (
                                <TabsList>
                                    {chat.runs.map((run) => (
                                        <TabsTrigger
                                            key={run.number}
                                            value={run.number}
                                        >
                                            Run {run.number}: {outcome(run)}
                                        </TabsTrigger>
                                    ))}
                                </TabsList>
                            )}
                            {chat.runs.map((run) => (
                                <TabsContent
                                    key={run.number}
                                    value={run.number}
                                    className="flex flex-col gap-6 pt-2"
                                >
                                    {groupTurns(run.lines).map(
                                        (turn, index) => (
                                            <AiTestChatTurn
                                                key={index}
                                                turn={turn}
                                                isPlainText={chat.isPlainText}
                                            />
                                        ),
                                    )}
                                </TabsContent>
                            ))}
                        </Tabs>
                    )}
                </div>
            </SheetContent>
        </Sheet>
    );
}
