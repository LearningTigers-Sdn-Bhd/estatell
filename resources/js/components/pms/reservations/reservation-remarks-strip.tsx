import { CreditCard, Package, Sparkles, Utensils } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { cn } from '@/lib/utils';

type Remark = App.Data.Reservations.ReservationRemarkData;

const icons: Record<App.Enums.RemarkKind, LucideIcon> = {
    housekeeping: Sparkles,
    dietary: Utensils,
    package: Package,
    payment: CreditCard,
};

/** The lines of a remark, without the blank lines staff type between items. */
function remarkItems(body: string): string[] {
    return body
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '');
}

/**
 * The booking's remarks under the page header, on every tab, in one row from laptop width up (2 columns on a tablet,
 * stacked on a phone), so the work area below keeps its height. Each kind is a chip: its icon, its first line and "+N"
 * for the other lines; the kind's label is the accessible name. A click or tap opens the whole remark, one bullet per
 * line. The unit panel shows the room's own the same way. Dietary uses the warning tone, as on the reservation cards. Nothing shows without remarks. See
 * docs/12-reservations/16-remarks.md.
 */
export function ReservationRemarksStrip({
    remarks,
    label = 'Remarks',
}: {
    remarks: Remark[];
    label?: string;
}) {
    if (remarks.length === 0) {
        return null;
    }

    return (
        <ul
            aria-label={label}
            className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4"
        >
            {remarks.map((remark) => (
                <li key={remark.kind} className="min-w-0">
                    <RemarkChip remark={remark} />
                </li>
            ))}
        </ul>
    );
}

function RemarkChip({ remark }: { remark: Remark }) {
    const Icon = icons[remark.kind];
    const items = remarkItems(remark.body);
    const more = items.length - 1;
    const dietary = remark.kind === 'dietary';

    return (
        <Popover>
            <PopoverTrigger
                aria-label={`${remark.label}: ${items.join('; ')}`}
                className={cn(
                    'flex w-full min-w-0 items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-left text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring',
                    dietary
                        ? 'bg-warning/10 text-warning-text hover:bg-warning/15'
                        : 'bg-muted hover:bg-muted/70',
                )}
            >
                <Icon aria-hidden className="size-4 shrink-0" />
                <span className="truncate">{items[0]}</span>
                {more > 0 && (
                    <span className="ms-auto shrink-0 text-xs font-medium tabular-nums">
                        +{more}
                    </span>
                )}
            </PopoverTrigger>
            <PopoverContent align="start" className="flex flex-col gap-2">
                <p className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                    <Icon aria-hidden className="size-3.5" />
                    {remark.label}
                </p>
                <ul
                    className={cn(
                        'flex flex-col gap-1 text-sm',
                        items.length > 1 && 'list-disc ps-4',
                    )}
                >
                    {items.map((item, index) => (
                        <li key={index} className="break-words">
                            {item}
                        </li>
                    ))}
                </ul>
            </PopoverContent>
        </Popover>
    );
}
