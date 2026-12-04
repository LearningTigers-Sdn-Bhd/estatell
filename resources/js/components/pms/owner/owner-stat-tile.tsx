import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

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
        <div className="flex flex-col gap-3 rounded-xl border bg-card p-4">
            <div className="flex items-center gap-2 text-xs text-muted-foreground">
                <Icon aria-hidden className="size-4 shrink-0 text-primary" />
                {title}
            </div>
            <div className="font-heading text-2xl font-semibold tabular-nums">
                {figure}
            </div>
        </div>
    );
}
