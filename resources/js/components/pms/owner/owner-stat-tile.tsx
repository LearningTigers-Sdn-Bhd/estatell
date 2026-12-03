import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** One figure in the owner dashboard strip. The strip supplies the border and dividers. */
export function OwnerStatTile({
    title,
    icon: Icon,
    figure,
}: {
    title: string;
    icon: LucideIcon;
    figure: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1 bg-card p-4">
            <div className="flex items-center gap-2 text-xs text-muted-foreground">
                <Icon aria-hidden className="size-3.5" />
                {title}
            </div>
            <div className="font-heading text-xl font-semibold tabular-nums">
                {figure}
            </div>
        </div>
    );
}
