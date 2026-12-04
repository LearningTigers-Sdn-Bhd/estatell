import { ArrowRight } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

type Change = App.Data.OwnerStatements.OwnerBankChangeData;

const when = new Intl.DateTimeFormat('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
});

/**
 * A first save has nothing before it, so it reads as "added" and lists the values instead of "empty → value". A single
 * field filled in later (for example a SWIFT code) is still a change.
 */
const isSetup = (change: Change) =>
    change.changes.length > 1 &&
    change.changes.every((item) => item.from === null);

/** Who changed the bank details and what changed, newest first. Account numbers arrive masked. */
export function BankHistory({ history }: { history: Change[] }) {
    if (history.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                No changes yet. Edits by the owner or the operator will show
                here.
            </p>
        );
    }

    return (
        <ol className="flex flex-col gap-6 border-s ps-5">
            {history.map((change, position) => {
                const owner = change.by === 'owner';
                const setup = isSetup(change);

                return (
                    <li
                        key={`${change.at}-${position}`}
                        className="relative flex flex-col gap-2"
                    >
                        <span
                            aria-hidden
                            className={cn(
                                'absolute -start-[1.6rem] top-1.5 size-2.5 rounded-full ring-4 ring-card',
                                owner ? 'bg-primary' : 'bg-muted-foreground/60',
                            )}
                        />
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <Badge variant={owner ? 'default' : 'secondary'}>
                                {owner ? 'Owner' : 'Operator'}
                            </Badge>
                            <span className="text-sm font-medium">
                                {change.userName ??
                                    (owner ? 'Owner' : 'Operator')}
                            </span>
                            <time
                                dateTime={change.at}
                                className="text-xs text-muted-foreground tabular-nums"
                            >
                                {when.format(new Date(change.at))}
                            </time>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {setup
                                ? 'Added bank details'
                                : 'Changed bank details'}
                        </p>
                        <dl className="divide-y rounded-lg border bg-muted/30 text-sm">
                            {change.changes.map((item) => (
                                <div
                                    key={item.field}
                                    className="grid gap-x-3 gap-y-0.5 px-3 py-2 sm:grid-cols-[8rem_1fr]"
                                >
                                    <dt className="text-muted-foreground">
                                        {item.field}
                                    </dt>
                                    <dd className="flex flex-wrap items-center gap-x-2 tabular-nums">
                                        {setup ? (
                                            <span>{item.to}</span>
                                        ) : (
                                            <>
                                                <span className="text-muted-foreground line-through">
                                                    {item.from ?? 'empty'}
                                                </span>
                                                <ArrowRight
                                                    aria-label="changed to"
                                                    className="size-3.5 text-muted-foreground"
                                                />
                                                <span className="font-medium">
                                                    {item.to ?? 'removed'}
                                                </span>
                                            </>
                                        )}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </li>
                );
            })}
        </ol>
    );
}
