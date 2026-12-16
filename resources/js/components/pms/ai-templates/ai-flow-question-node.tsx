import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Lock } from 'lucide-react';
import { AiBlockFrame } from '@/components/pms/ai-templates/ai-block-frame';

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
        <AiBlockFrame
            kind="when"
            label="When the guest…"
            name={label}
            selected={selected}
            frozen={frozen}
            className="h-30 w-64"
            badge={
                isLocked && (
                    <Lock aria-label="Locked rule" className="size-3.5" />
                )
            }
            handles={
                <>
                    <Handle
                        type="target"
                        position={Position.Left}
                        isConnectable={false}
                    />
                    <Handle
                        id="start"
                        type="source"
                        position={Position.Right}
                    />
                </>
            }
        >
            <p className="line-clamp-3 text-base leading-snug font-medium break-words">
                {label}
            </p>
        </AiBlockFrame>
    );
}
