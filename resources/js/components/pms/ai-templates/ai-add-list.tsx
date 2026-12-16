import { PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import {
    addableKinds,
    kindHelp,
    kindLabels,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { useSummaryHidden } from '@/components/pms/use-summary-hidden';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';

/**
 * The ADD column of the AI template canvas. Each block goes after the picked block, or first in a picked rule that has
 * no first block. New rules are added in the trigger panel. It collapses to icons, and the browser remembers that. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#adding-and-deleting.
 */
export function AiAddList({
    addAfterRefusal,
    onAdd,
}: {
    /** Why nothing can be added now, or null when they can. */
    addAfterRefusal: string | null;
    onAdd: (kind: AddableKind) => void;
}) {
    const [collapsed, toggle] = useSummaryHidden('ai-rules.add-list-collapsed');
    const toggleLabel = collapsed ? 'Expand the list' : 'Collapse the list';

    return (
        <nav
            aria-label="Add a block"
            className={cn(
                'flex shrink-0 flex-col gap-1 overflow-y-auto border-r p-2',
                collapsed ? 'items-center' : 'w-56',
            )}
        >
            <div className="flex items-center justify-between pb-1">
                {!collapsed && (
                    <span className="px-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                        Add
                    </span>
                )}
                <Tooltip key="toggle">
                    <TooltipTrigger
                        render={
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                aria-label={toggleLabel}
                                aria-expanded={!collapsed}
                                onClick={toggle}
                            />
                        }
                    >
                        {collapsed ? <PanelLeftOpen /> : <PanelLeftClose />}
                    </TooltipTrigger>
                    <TooltipContent side="right">{toggleLabel}</TooltipContent>
                </Tooltip>
            </div>
            {addableKinds.map((kind) =>
                collapsed ? (
                    <Tooltip key={kind}>
                        <TooltipTrigger
                            render={
                                // Not `disabled`, so the tooltip can still say why nothing can be added.
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    aria-label={`Add ${kindLabels.get(kind)}`}
                                    aria-disabled={addAfterRefusal !== null}
                                    className="aria-disabled:opacity-50"
                                    onClick={() =>
                                        addAfterRefusal === null && onAdd(kind)
                                    }
                                />
                            }
                        >
                            <AiKindIcon kind={kind} />
                        </TooltipTrigger>
                        <TooltipContent
                            side="right"
                            className="flex-col items-start gap-0"
                        >
                            <span className="font-medium">
                                {kindLabels.get(kind)}
                            </span>
                            <span>{addAfterRefusal ?? kindHelp.get(kind)}</span>
                        </TooltipContent>
                    </Tooltip>
                ) : (
                    <button
                        key={kind}
                        type="button"
                        disabled={addAfterRefusal !== null}
                        onClick={() => onAdd(kind)}
                        className="flex items-start gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted disabled:pointer-events-none disabled:opacity-50"
                    >
                        <AiKindIcon kind={kind} className="mt-0.5" />
                        <span className="flex flex-col">
                            <span className="font-medium">
                                {kindLabels.get(kind)}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {addAfterRefusal ?? kindHelp.get(kind)}
                            </span>
                        </span>
                    </button>
                ),
            )}
        </nav>
    );
}
