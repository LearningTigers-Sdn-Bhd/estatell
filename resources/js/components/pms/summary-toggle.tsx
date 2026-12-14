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
}: {
    hidden: boolean;
    onToggle: () => void;
    name?: string;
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
