import { CircleAlert, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * The end of a booking line. Below `2xl` it is one row under the fields: why the line cannot be booked, or what the price
 * is for, then the price and the remove button. From `2xl` the price and the remove button are the line's last two
 * columns, and an error goes on its own row below.
 */
export function LinePriceRow({
    error,
    label,
    canRemove,
    onRemove,
    children,
}: {
    error: string | null;
    /** What the price is for, or what the line still needs. Hidden from `2xl`, where the column has a header. */
    label: string;
    canRemove: boolean;
    onRemove: () => void;
    /** The price. */
    children: React.ReactNode;
}) {
    return (
        <div className="col-span-full -mx-3 -mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 border-t px-3 py-2 2xl:contents">
            {error === null ? (
                <span className="min-w-0 flex-1 text-sm text-muted-foreground 2xl:hidden">
                    {label}
                </span>
            ) : (
                <p className="flex min-w-0 flex-1 basis-64 items-start gap-2 text-sm text-destructive 2xl:order-2 2xl:col-span-full">
                    <CircleAlert
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0"
                    />
                    {error}
                </p>
            )}
            <div className="ml-auto flex items-center gap-1 2xl:contents">
                <div className="flex items-center justify-end">{children}</div>
                <div className="flex items-center justify-end">
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Remove this line"
                        disabled={!canRemove}
                        onClick={onRemove}
                    >
                        <Trash2 />
                    </Button>
                </div>
            </div>
        </div>
    );
}
