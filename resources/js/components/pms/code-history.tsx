import { ChevronRight } from 'lucide-react';
import { formatDate } from '@/components/pms/date-text';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

/**
 * The past codes of a charge item, discount, payment method, facility or fare, newest first, under its Code field.
 * Shows nothing until the code or its name has changed once.
 */
export function CodeHistory({
    history,
}: {
    history: App.Data.Catalogues.TransactionCodeVersionData[];
}) {
    if (history.length < 2) {
        return null;
    }

    return (
        <Collapsible className="flex flex-col gap-2">
            <CollapsibleTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="xs"
                        className="group/history self-start"
                    />
                }
            >
                <ChevronRight className="transition-transform group-data-[panel-open]/history:rotate-90" />
                Code history ({history.length})
            </CollapsibleTrigger>
            <CollapsibleContent>
                <ul className="flex flex-col gap-1 text-sm">
                    {history.map((version) => (
                        <li
                            key={version.effectiveFrom}
                            className="flex flex-wrap gap-x-2 text-muted-foreground"
                        >
                            <time
                                dateTime={version.effectiveFrom}
                                className="tabular-nums"
                            >
                                From {formatDate(version.effectiveFrom)}
                            </time>
                            <span className="font-medium text-foreground">
                                {version.code}
                            </span>
                            <span>{version.name}</span>
                            <span>
                                {version.changedBy
                                    ? `by ${version.changedBy}`
                                    : 'original'}
                            </span>
                        </li>
                    ))}
                </ul>
            </CollapsibleContent>
        </Collapsible>
    );
}
