import type { ReactNode } from 'react';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { cn } from '@/lib/utils';

/**
 * The border and header of each trigger and block kind, in its icon's swatch colour. The tint stays at 10%: at 15% the
 * label no longer reaches 4.5:1 in light mode.
 */
const kindTones = new Map<string, { border: string; header: string }>([
    [
        'always',
        {
            border: 'border-swatch-green/40',
            header: 'bg-swatch-green/10 text-swatch-green',
        },
    ],
    [
        'when',
        {
            border: 'border-swatch-blue/40',
            header: 'bg-swatch-blue/10 text-swatch-blue',
        },
    ],
    [
        'step',
        {
            border: 'border-swatch-teal/40',
            header: 'bg-swatch-teal/10 text-swatch-teal',
        },
    ],
    [
        'if',
        {
            border: 'border-swatch-amber/40',
            header: 'bg-swatch-amber/10 text-swatch-amber',
        },
    ],
    [
        'merge',
        {
            border: 'border-swatch-gray/40',
            header: 'bg-swatch-gray/10 text-swatch-gray',
        },
    ],
    [
        'tool',
        {
            border: 'border-swatch-violet/40',
            header: 'bg-swatch-violet/10 text-swatch-violet',
        },
    ],
    [
        'need',
        {
            border: 'border-swatch-orange/40',
            header: 'bg-swatch-orange/10 text-swatch-orange',
        },
    ],
]);

/**
 * The card of a trigger, a question or a block on the AI template canvas: a header in its kind's colour, then its
 * content. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function AiBlockFrame({
    kind,
    label,
    badge,
    selected,
    frozen = false,
    handles,
    className,
    children,
}: {
    kind: string;
    label: ReactNode;
    /** At the right end of the header, such as the lock. */
    badge?: ReactNode;
    selected: boolean;
    /** A From template rule on a property: the body is grey, so it looks read only. */
    frozen?: boolean;
    /** The points where arrows start and end. They sit on the edges of the card. */
    handles: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    const tone = kindTones.get(kind);

    return (
        <div
            className={cn(
                'flex flex-col rounded-lg border bg-card text-card-foreground',
                !frozen && 'shadow-xs',
                tone?.border,
                selected && 'ring-2 ring-ring',
                className,
            )}
        >
            <div
                className={cn(
                    'flex items-center justify-between gap-2 rounded-t-lg px-3 py-1.5 text-xs font-medium tracking-wide uppercase',
                    tone?.header,
                )}
            >
                <span className="flex items-center gap-1.5">
                    <AiKindIcon kind={kind} />
                    {label}
                </span>
                {badge}
            </div>
            <div
                className={cn(
                    'flex flex-1 flex-col gap-1 rounded-b-lg px-3 py-2',
                    frozen && 'bg-muted',
                )}
            >
                {children}
            </div>
            {handles}
        </div>
    );
}
