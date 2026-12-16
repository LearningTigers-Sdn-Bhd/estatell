import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { triggerLabels } from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { cn } from '@/lib/utils';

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
        <div
            className={cn(
                'flex h-18 w-40 flex-col justify-center rounded-xl border bg-card px-4 text-card-foreground shadow-xs',
                selected && 'ring-2 ring-ring',
            )}
        >
            <span className="flex items-center gap-1.5 text-sm font-medium tracking-wide uppercase">
                <AiKindIcon kind={trigger} />
                {triggerLabels[trigger]}
            </span>
            <span className="text-xs text-muted-foreground tabular-nums">
                {ruleCount === 0
                    ? 'No rules yet'
                    : ruleCount === 1
                      ? '1 rule'
                      : `${ruleCount} rules`}
            </span>
            {/* Only a question points at blocks, so WHEN's exit cannot be dragged. */}
            <Handle
                id="start"
                type="source"
                position={Position.Right}
                isConnectable={trigger === 'always'}
            />
        </div>
    );
}
