import type { ReactElement } from 'react';
import {
    firstBlockKinds,
    kindHelp,
    kindLabels,
} from '@/components/pms/ai-templates/ai-flow-edit';
import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

/** Picks the kind of a rule's first block. See docs/35-ai-assistant/08-ai-templates-admin.md#adding-and-deleting. */
export function AiFirstBlockMenu({
    trigger,
    onPick,
}: {
    /** The button that opens the menu. */
    trigger: ReactElement;
    onPick: (kind: AddableKind) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger render={trigger} />
            <DropdownMenuContent className="w-64">
                {firstBlockKinds.map((kind) => (
                    <DropdownMenuItem
                        key={kind}
                        className="items-start gap-2"
                        onClick={() => onPick(kind)}
                    >
                        <AiKindIcon kind={kind} className="mt-0.5" />
                        <span className="flex flex-col">
                            <span className="font-medium">
                                {kindLabels.get(kind)}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {kindHelp.get(kind)}
                            </span>
                        </span>
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
