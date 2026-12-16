import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { AiBlockFrame } from '@/components/pms/ai-templates/ai-block-frame';
import { triggerLabels } from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';

export type AiFlowTriggerNode = Node<
    { trigger: Trigger; ruleCount: number },
    'trigger'
>;

/**
 * ALWAYS or WHEN on the AI template canvas: a small fixed box with one exit, shared by all its rules. See
 * docs/35-ai-assistant/07-ai-templates.md#triggers.
 */
export function AiFlowTriggerNodeView({
    data: { trigger, ruleCount },
    selected,
}: NodeProps<AiFlowTriggerNode>) {
    return (
        <AiBlockFrame
            kind={trigger}
            label={triggerLabels[trigger]}
            name={triggerLabels[trigger]}
            selected={selected}
            className="h-20 w-40"
            handles={
                // Only a question points at blocks, so WHEN's exit cannot be dragged.
                <Handle
                    id="start"
                    type="source"
                    position={Position.Right}
                    isConnectable={trigger === 'always'}
                />
            }
        >
            <span className="text-base text-muted-foreground tabular-nums">
                {ruleCount === 0
                    ? 'No rules yet'
                    : ruleCount === 1
                      ? '1 rule'
                      : `${ruleCount} rules`}
            </span>
        </AiBlockFrame>
    );
}
