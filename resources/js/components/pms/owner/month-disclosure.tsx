import { ChevronDown } from 'lucide-react';
import type { ReactNode } from 'react';

export function MonthDisclosure({
    month,
    headline,
    fields,
}: {
    month: ReactNode;
    headline: ReactNode;
    fields: [string, ReactNode][];
}) {
    return (
        <details className="group border-b text-sm">
            <summary className="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 rounded-sm py-3 focus-visible:outline-ring">
                <span className="font-medium">{month}</span>
                <span className="ml-auto text-right tabular-nums">
                    {headline}
                </span>
                <span className="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground group-open:bg-secondary group-open:text-foreground">
                    <ChevronDown
                        aria-hidden
                        className="size-4 group-open:rotate-180 motion-safe:transition-transform"
                    />
                </span>
            </summary>
            <dl className="mb-3 grid gap-2 border-l-2 py-1 pl-3">
                {fields.map(([label, value]) => (
                    <div
                        key={label}
                        className="flex flex-wrap justify-between gap-2"
                    >
                        <dt className="text-muted-foreground">{label}</dt>
                        <dd className="tabular-nums">{value}</dd>
                    </div>
                ))}
            </dl>
        </details>
    );
}
