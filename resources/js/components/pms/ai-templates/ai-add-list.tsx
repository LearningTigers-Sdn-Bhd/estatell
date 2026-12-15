import {
    CircleDot,
    GitBranch,
    GitMerge,
    MessageCircleQuestion,
    MoveRight,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import {
    addableKinds,
    kindLabels,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { cn } from '@/lib/utils';

const kindHelp = new Map<AddableKind, { icon: LucideIcon; text: string }>([
    ['always', { icon: CircleDot, text: 'A new rule for every reply' }],
    [
        'when',
        {
            icon: MessageCircleQuestion,
            text: 'A new rule for one kind of question',
        },
    ],
    ['if', { icon: GitBranch, text: 'A choice, with Yes and Else' }],
    ['step', { icon: MoveRight, text: 'What the AI should do' }],
    ['merge', { icon: GitMerge, text: 'Joins arrows into one' }],
]);

/**
 * The ADD column of the AI template canvas. Always and When start a new rule; If, Step and Merge go after the picked
 * block. See docs/35-ai-assistant/08-ai-templates-admin.md#adding-and-deleting.
 */
export function AiAddList({
    addAfterRefusal,
    onAdd,
}: {
    /** Why If, Step and Merge cannot be added now, or null when they can. */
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
                const { icon: Icon, text } = kindHelp.get(kind)!;
                const refusal =
                    kind === 'always' || kind === 'when'
                        ? null
                        : addAfterRefusal;

                return (
                    <button
                        key={kind}
                        type="button"
                        disabled={refusal !== null}
                        onClick={() => onAdd(kind)}
                        className={cn(
                            'flex items-start gap-2 rounded-md px-2 py-1.5 text-left text-sm hover:bg-muted disabled:pointer-events-none disabled:opacity-50',
                        )}
                    >
                        <Icon
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="flex flex-col">
                            <span className="font-medium">
                                {kindLabels.get(kind)}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {refusal ?? text}
                            </span>
                        </span>
                    </button>
                );
            })}
        </nav>
    );
}
