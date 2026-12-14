import type { LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * One icon button on the hover layer of an image tile (View, Edit, Delete), as on the property logo and the blog
 * cover.
 */
export function ImageTileAction({
    icon: Icon,
    label,
    loading = false,
    onClick,
}: {
    icon: LucideIcon;
    label: string;
    loading?: boolean;
    onClick: () => void;
}) {
    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <Button
                        type="button"
                        variant="secondary"
                        size="icon-sm"
                        aria-label={label}
                        disabled={loading}
                        focusableWhenDisabled
                        onClick={onClick}
                    />
                }
            >
                {loading ? <Spinner /> : <Icon />}
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
