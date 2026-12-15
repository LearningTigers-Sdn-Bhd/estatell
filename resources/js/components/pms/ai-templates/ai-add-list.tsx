import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import {
    addableKinds,
    kindLabels,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';

const kindHelp = new Map<AddableKind, string>([
    ['step', 'What the AI should do'],
    ['need', 'Details to ask the guest for first'],
    ['if', 'A choice, with Yes and Else'],
    ['tool', 'Calls a tool, with Found and None'],
    ['merge', 'Joins arrows into one'],
]);

/**
 * The ADD column of the AI template canvas. Each block goes after the picked block, or first in a picked rule that has
 * no first block. New rules are added in the trigger panel. See docs/35-ai-assistant/08-ai-templates-admin.md#adding-and-deleting.
 */
export function AiAddList({
    addAfterRefusal,
    onAdd,
}: {
    /** Why nothing can be added now, or null when they can. */
    addAfterRefusal: string | null;
    onAdd: (kind: AddableKind) => void;
}) {
    return (
        <nav
            aria-label="Add a block"
            className="flex w-56 shrink-0 flex-col gap-1 overflow-y-auto border-r p-2"
        >
            <span className="px-2 pt-1 pb-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                Add
            </span>
            {addableKinds.map((kind) => {
                return (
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
                );
            })}
        </nav>
    );
}
