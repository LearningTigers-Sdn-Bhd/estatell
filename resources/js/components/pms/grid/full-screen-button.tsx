import { Maximize2, Minimize2 } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

/**
 * Gives a Grid calendar page the whole browser window, without the navbar, breadcrumbs and rail, or brings them back. It is not
 * the browser's own full screen, because there Esc would leave it while Esc also drops a drag and closes a menu here. See `useFullScreen`.
 */
export function FullScreenButton({
    fullScreen,
    onChange,
}: {
    fullScreen: boolean;
    onChange: (fullScreen: boolean) => void;
}) {
    const label = fullScreen ? 'Exit full screen' : 'Full screen';

    return (
        <Tooltip>
            <TooltipTrigger
                render={
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={label}
                        onClick={() => onChange(!fullScreen)}
                    />
                }
            >
                {fullScreen ? <Minimize2 /> : <Maximize2 />}
            </TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
