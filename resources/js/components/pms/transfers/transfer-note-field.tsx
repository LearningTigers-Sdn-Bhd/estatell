import { router } from '@inertiajs/react';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { note as noteRoute } from '@/routes/transfers';

type Row = App.Data.Transfers.TransferRunRowData;

/**
 * The Note of one Transfers row, edited in place as on Boat Trips: it saves when it loses focus or on Enter, and Escape
 * puts the old text back. Without `canEdit` it shows the text only. See docs/24-transportation/09-transfers-page.md#tick-and-note.
 */
export function TransferNoteField({
    row,
    canEdit,
    className,
}: {
    row: Row;
    canEdit: boolean;
    className?: string;
}) {
    if (!canEdit) {
        return row.note ? (
            <span className={cn('text-muted-foreground', className)}>
                {row.note}
            </span>
        ) : null;
    }

    const save = (value: string) => {
        const next = value.trim() === '' ? null : value.trim();

        if (next === (row.note ?? null)) {
            return;
        }

        router.put(
            noteRoute.url({ transfer: row.id }),
            { note: next },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <Input
            key={`${row.id}:${row.note ?? ''}`}
            defaultValue={row.note ?? ''}
            maxLength={200}
            placeholder="e.g. Child seat"
            aria-label={`Note for ${row.unit} · ${row.guest ?? row.reference}`}
            className={className}
            onBlur={(event) => save(event.target.value)}
            onKeyDown={(event) => {
                if (event.key === 'Enter') {
                    event.currentTarget.blur();
                }

                if (event.key === 'Escape') {
                    event.currentTarget.value = row.note ?? '';
                    event.currentTarget.blur();
                }
            }}
        />
    );
}
