import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Plus } from 'lucide-react';
import { createContext, useContext } from 'react';
import { AiFirstBlockMenu } from '@/components/pms/ai-templates/ai-first-block-menu';
import type { AddableKind } from '@/components/pms/ai-templates/ai-flow-edit';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { useZoomedOutText } from '@/components/pms/ai-templates/use-zoomed-out-text';

/** `ruleKey` is the rule that needs a first block, or null for the box that adds a rule. */
export type AiFlowAddNode = Node<
    { trigger: Trigger; ruleKey: string | null },
    'add'
>;

/** A new rule when `ruleKey` is null, else that rule's first block. `kind` is null only for a new question. */
export type AddFromCanvas = (
    trigger: Trigger,
    ruleKey: string | null,
    kind: AddableKind | null,
) => void;

/** The canvas's add handler, for its add boxes. Not in their node data, which would change on every render. */
export const AiFlowAddContext = createContext<AddFromCanvas | undefined>(
    undefined,
);

const boxClass =
    'nopan flex h-30 items-center justify-center gap-2 rounded-lg border-2 border-dashed border-muted-foreground/70 bg-background text-base font-medium text-foreground hover:border-foreground hover:bg-muted';

/**
 * A dashed add box: after a trigger's last rule, or in the place of a rule's missing first block. It is only a hint on
 * the canvas: never saved, and not read by the AI. A new question is added at once; the others ask for the first block.
 */
export function AiFlowAddNodeView({
    data: { trigger, ruleKey },
}: NodeProps<AiFlowAddNode>) {
    const onAdd = useContext(AiFlowAddContext);
    const zoomedOutText = useZoomedOutText();
    const textStyle = { fontSize: zoomedOutText ?? undefined };
    const plusClass = zoomedOutText === null ? 'size-4' : 'size-6';

    return (
        <>
            <Handle
                type="target"
                position={Position.Left}
                isConnectable={false}
                className="invisible"
            />
            {trigger === 'when' && ruleKey === null ? (
                // As wide as the question block that takes its place.
                <button
                    type="button"
                    className={`${boxClass} w-64`}
                    style={textStyle}
                    onClick={() => onAdd?.(trigger, null, null)}
                >
                    <Plus aria-hidden className={plusClass} />
                    Add question
                </button>
            ) : (
                <AiFirstBlockMenu
                    trigger={
                        <button
                            type="button"
                            className={`${boxClass} w-72`}
                            style={textStyle}
                        >
                            <Plus aria-hidden className={plusClass} />
                            {ruleKey === null ? 'Add rule' : 'Add first block'}
                        </button>
                    }
                    onPick={(kind) => onAdd?.(trigger, ruleKey, kind)}
                />
            )}
        </>
    );
}
