import { Check, ChevronRight, X } from 'lucide-react';
import type { ChatTurn } from '@/components/pms/ai-templates/ai-test-chat-turns';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Message,
    MessageContent,
    MessageResponse,
} from '@/components/ui/message';

function Mark({ passed }: { passed: boolean }) {
    return passed ? (
        <Check
            aria-label="Passed"
            className="mt-0.5 size-4 shrink-0 text-success"
        />
    ) : (
        <X
            aria-label="Failed"
            className="mt-0.5 size-4 shrink-0 text-destructive"
        />
    );
}

function summary(checks: ChatTurn['checks']): string {
    const failed = checks.filter((check) => !check.passed).length;

    if (failed > 0) {
        return `${failed} of ${checks.length} checks failed`;
    }

    return checks.length === 1
        ? '1 check passed'
        : `${checks.length} checks passed`;
}

/** The checks on one reply: one line when they all passed, open when one failed. */
function Checks({ checks }: { checks: ChatTurn['checks'] }) {
    const passed = checks.every((check) => check.passed);

    return (
        <Collapsible defaultOpen={!passed}>
            <CollapsibleTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="group/checks -ml-2"
                    />
                }
            >
                <Mark passed={passed} />
                {summary(checks)}
                <ChevronRight
                    aria-hidden
                    className="text-muted-foreground transition-transform group-data-[panel-open]/checks:rotate-90"
                />
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="mt-1 flex flex-col gap-2 rounded-lg border p-3 text-sm">
                    {checks.map((check, index) => (
                        <li key={index} className="flex gap-2">
                            <Mark passed={check.passed} />
                            <span className="min-w-0 break-words">
                                {check.text}
                            </span>
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}

/** One guest message of a played test case, the AI's reply in its own bubble, and the checks under it. */
export function AiTestChatTurn({
    turn,
    isPlainText,
}: {
    turn: ChatTurn;
    isPlainText: boolean;
}) {
    return (
        <div className="flex flex-col gap-4">
            <Message from="user">
                <span className="self-end text-xs text-muted-foreground">
                    Guest
                </span>
                <MessageContent>
                    <p className="break-words whitespace-pre-wrap">
                        {turn.guest}
                    </p>
                </MessageContent>
            </Message>
            <Message from="assistant">
                <span className="text-xs text-muted-foreground">
                    {['AI', ...new Set(turn.tools)].join(' · ')}
                </span>
                {turn.reply === null ? (
                    <p className="text-sm text-warning-text">
                        The AI did not answer.
                    </p>
                ) : (
                    <MessageContent className="rounded-lg border px-4 py-3">
                        {isPlainText ? (
                            <p className="break-words whitespace-pre-wrap">
                                {turn.reply}
                            </p>
                        ) : (
                            <MessageResponse>{turn.reply}</MessageResponse>
                        )}
                    </MessageContent>
                )}
                {turn.checks.length > 0 && <Checks checks={turn.checks} />}
            </Message>
        </div>
    );
}
