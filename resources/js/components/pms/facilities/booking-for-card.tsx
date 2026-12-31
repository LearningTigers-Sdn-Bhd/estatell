import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';

/** Who a booking of the Book flow is for: "Tan Mei Ling", "Walk-in, paid by Borneo Dream". */
export type BookingFor = { icon: LucideIcon; name: string; detail: string };

/** The owner picked in the Book flow's For step, on the Book Sheet that follows. **Change** goes back to that step. */
export function BookingForCard({
    owner,
    onChange,
}: {
    owner: BookingFor;
    onChange?: () => void;
}) {
    return (
        <div className="flex items-center gap-3 rounded-lg border px-3 py-2">
            <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                <owner.icon className="size-4" />
            </span>
            <div className="flex min-w-0 flex-1 flex-col sm:flex-row sm:items-baseline sm:gap-2">
                <span className="text-sm font-medium wrap-break-word sm:truncate">
                    {owner.name}
                </span>
                <span className="text-sm wrap-break-word text-muted-foreground sm:truncate">
                    {owner.detail}
                </span>
            </div>
            {onChange && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={onChange}
                >
                    Change
                </Button>
            )}
        </div>
    );
}
