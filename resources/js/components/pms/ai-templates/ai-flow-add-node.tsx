import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Plus } from 'lucide-react';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { cn } from '@/lib/utils';

/** `ruleKey` is the rule that needs a first block, or null for the box that adds a rule. */
export type AiFlowAddNode = Node<
    { trigger: Trigger; ruleKey: string | null },
    'add'
>;

/**
 * A dashed add box: after a trigger's last rule, or in the place of a rule's missing first block. It is only a hint on the canvas: never saved, and not read by the AI.
 * The canvas handles the click, also from the keyboard, as it bubbles up from the button.
 */
export function AiFlowAddNodeView({
    data: { trigger, ruleKey },
}: NodeProps<AiFlowAddNode>) {
    return (
        <>
            <Handle
                type="target"
                position={Position.Left}
                isConnectable={false}
                className="invisible"
            />
            <button
                type="button"
                className={cn(
                    'flex min-h-25 w-64 items-center justify-center gap-2 rounded-lg border border-dashed bg-background text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground',
                    // As wide as the question block that takes its place.
                    ruleKey === null && trigger === 'when' && 'w-56',
                )}
            >
                <Plus aria-hidden className="size-4" />
                {ruleKey !== null
                    ? 'Add step'
                    : trigger === 'always'
                      ? 'Add rule'
                      : 'Add question'}
            </button>
        </>
    );
}
