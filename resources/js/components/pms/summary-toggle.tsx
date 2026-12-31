import { PanelRightClose, PanelRightOpen } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * Hides or shows a Workspace side panel: the reservation summary on the Units and Guests tabs, or the blog editor's
 * preview. `name` is the panel's name in the label.
 */
export function SummaryToggle({
    hidden,
    onToggle,
    name = 'summary',
    className,
}: {
    hidden: boolean;
    onToggle: () => void;
    name?: string;
    /** For layout, such as `max-lg:hidden` where the panel always shows on a small screen. */
    className?: string;
}) {
    const label = hidden ? `Show ${name}` : `Hide ${name}`;

    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <Button
                        variant="outline"
                        size="icon"
                        aria-label={label}
                        aria-pressed={hidden}
                        className={className}
                        onClick={onToggle}
                    />
                }
            >
                {hidden ? <PanelRightOpen /> : <PanelRightClose />}
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
