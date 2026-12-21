import { Eye, Pencil, Trash2, Upload } from 'lucide-react';
import { ImageTileAction } from '@/components/pms/image-tile-action';
import { cn } from '@/lib/utils';

/**
 * A logo in a rounded tile. Empty, it is an **Upload logo** button. With a logo, View, Edit and Delete show on hover,
 * focus or touch. View shows only with `onView`. Shared by the property logo and the booking source logo.
 */
export function LogoTile({
    url,
    alt,
    loading = false,
    onPick,
    onView,
    onEdit,
    onDelete,
    className,
}: {
    url: string | null;
    alt: string;
    /** The current logo is loading for Edit. */
    loading?: boolean;
    onPick: () => void;
    onView?: () => void;
    onEdit: () => void;
    onDelete: () => void;
    /** Changes the frame of a filled tile, for example an outline in place of the shadow. */
    className?: string;
}) {
    if (!url) {
        return (
            <button
                type="button"
                className="flex size-32 flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-muted-foreground/40 bg-card text-muted-foreground transition-colors outline-none hover:border-muted-foreground/70 hover:bg-muted hover:text-foreground focus-visible:ring-3 focus-visible:ring-ring/50"
                onClick={onPick}
            >
                <Upload className="size-5" />
                <span className="text-sm">Upload logo</span>
            </button>
        );
    }

    return (
        <div
            className={cn(
                'group relative flex size-32 items-center justify-center overflow-hidden rounded-2xl bg-muted shadow-lg ring-4 ring-card',
                className,
            )}
        >
            <img src={url} alt={alt} className="size-full object-contain" />
            <div className="absolute inset-0 flex items-center justify-center gap-1 bg-foreground/60 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100 pointer-coarse:opacity-100">
                {onView && (
                    <ImageTileAction
                        icon={Eye}
                        label="View logo"
                        onClick={onView}
                    />
                )}
                <ImageTileAction
                    icon={Pencil}
                    label="Edit logo"
                    loading={loading}
                    onClick={onEdit}
                />
                <ImageTileAction
                    icon={Trash2}
                    label="Delete logo"
                    onClick={onDelete}
                />
            </div>
        </div>
    );
}
