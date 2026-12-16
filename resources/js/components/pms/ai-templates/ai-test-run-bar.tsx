import { formatDistanceToNow } from 'date-fns';
import { Play } from 'lucide-react';
import type { ReactNode } from 'react';
import type { ResultCounts } from '@/components/pms/ai-templates/ai-test-case-groups';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

/** "40 of 40 passed · 32 to run again · 3 not run yet", over the latest result of every case. */
function summary(counts: ResultCounts): string {
    const ran = counts.passed + counts.failed;

    if (ran + counts.outdated === 0) {
        return 'Not run yet';
    }

    return [
        ran > 0 && `${counts.passed} of ${ran} passed`,
        counts.outdated > 0 && `${counts.outdated} to run again`,
        counts.notRun > 0 && `${counts.notRun} not run yet`,
    ]
        .filter(Boolean)
        .join(' · ');
}

/** How the test cases went and the buttons that run them. `action` sits after the run buttons. */
export function AiTestRunBar({
    run,
    counts,
    hasKey,
    starting,
    onRun,
    action,
}: {
    run: App.Data.AiAssistant.AiTestRunData | null;
    counts: ResultCounts;
    hasKey: boolean;
    starting: boolean;
    onRun: (cases?: { failed: boolean }) => void;
    action: ReactNode;
}) {
    const running = run?.isRunning ?? false;
    const disabled = running || starting || !hasKey;

    return (
        <div className="flex flex-wrap items-start justify-between gap-2">
            <div className="flex min-w-0 flex-col" aria-live="polite">
                <p className="font-medium tabular-nums">
                    {running && run
                        ? `Running ${run.done} of ${run.total}`
                        : summary(counts)}
                </p>
                <p className="text-sm text-muted-foreground tabular-nums">
                    {!hasKey
                        ? 'Set AI_EVAL_OPENAI_KEY on the server to run tests.'
                        : running
                          ? 'You can leave this page. The run goes on.'
                          : run?.finishedAt
                            ? `Last run ${formatDistanceToNow(new Date(run.finishedAt), { addSuffix: true })} · US$ ${run.cost}`
                            : 'A run asks the AI every case and checks its replies.'}
                </p>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button
                    disabled={disabled}
                    focusableWhenDisabled
                    onClick={() => onRun()}
                >
                    {running || starting ? (
                        <Spinner data-icon="inline-start" />
                    ) : (
                        <Play data-icon="inline-start" />
                    )}
                    Run all
                </Button>
                {counts.retry > 0 && (
                    <Button
                        variant="outline"
                        disabled={disabled}
                        focusableWhenDisabled
                        onClick={() => onRun({ failed: true })}
                    >
                        Run {counts.retry} failed
                    </Button>
                )}
                {action}
            </div>
        </div>
    );
}
