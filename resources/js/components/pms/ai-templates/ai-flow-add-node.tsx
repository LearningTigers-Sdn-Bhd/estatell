import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Plus } from 'lucide-react';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';

export type AiFlowAddNode = Node<{ trigger: Trigger }, 'add'>;

/**
 * The dashed add box after a trigger's last rule. It is only a hint on the canvas: never saved, and not read by the AI.
 * The canvas handles the click, also from the keyboard, as it bubbles up from the button.
 */
export function AiFlowAddNodeView({
    data: { trigger },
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
                className="flex min-h-25 w-64 items-center justify-center gap-2 rounded-lg border border-dashed bg-background text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
            >
                <Plus aria-hidden className="size-4" />
                {trigger === 'always' ? 'Add rule' : 'Add question'}
            </button>
        </>
    );
}
