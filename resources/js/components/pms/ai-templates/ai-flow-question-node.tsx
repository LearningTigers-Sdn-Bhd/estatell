import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Lock } from 'lucide-react';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { cn } from '@/lib/utils';

export type AiFlowQuestionNode = Node<
    {
        ruleKey: string;
        /** The rule's question, or "New rule" before it has one. */
        label: string;
        isLocked: boolean;
        /** A From template rule on a property: shown, not changed. */
        frozen: boolean;
        /** The node it stays level with: the rule's first block, or its dashed box. */
        besideId: string;
    },
    'question'
>;

/**
 * What the guest wants, between WHEN and the first block of one rule. Drawn from the rule, never saved. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function AiFlowQuestionNodeView({
    data: { label, isLocked, frozen },
    selected,
}: NodeProps<AiFlowQuestionNode>) {
    return (
        <div
            className={cn(
                'flex min-h-25 w-56 flex-col gap-1 rounded-lg border bg-card px-3 py-2 text-card-foreground shadow-xs',
                frozen && 'bg-muted shadow-none',
                selected && 'ring-2 ring-ring',
            )}
        >
            <Handle
                type="target"
                position={Position.Left}
                isConnectable={false}
            />
            <div className="flex items-center justify-between gap-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                <span className="flex items-center gap-1.5">
                    <AiKindIcon kind="when" />
                    When the guest…
                </span>
                {isLocked && (
                    <Lock aria-label="Locked rule" className="size-3.5" />
                )}
            </div>
            <p className="line-clamp-3 text-sm font-medium break-words">
                {label}
            </p>
            <Handle id="start" type="source" position={Position.Right} />
        </div>
    );
}
