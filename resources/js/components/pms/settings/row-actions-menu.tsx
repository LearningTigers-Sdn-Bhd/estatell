import { MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/**
 * The ⋯ menu at the end of a settings list row: Edit, and Delete when `onDelete` is given. A `deleteBlockedReason`
 * turns Delete off and shows the reason under it.
 */
export function RowActionsMenu({
    name,
    onEdit,
    onDelete,
    deleteBlockedReason,
}: {
    name: string;
    onEdit: () => void;
    onDelete?: () => void;
    deleteBlockedReason?: string | null;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label={`Actions for ${name}`}
                    />
                }
            >
                <MoreHorizontal />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-auto">
                <DropdownMenuItem onClick={onEdit}>
                    <Pencil />
                    Edit
                </DropdownMenuItem>
                {onDelete && (
                    <>
                        <DropdownMenuItem
                            variant="destructive"
                            disabled={!!deleteBlockedReason}
                            onClick={onDelete}
                        >
                            <Trash2 />
                            Delete
                        </DropdownMenuItem>
                        {deleteBlockedReason && (
                            <p className="w-64 px-1.5 py-1 text-xs text-muted-foreground">
                                {deleteBlockedReason}
                            </p>
                        )}
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
