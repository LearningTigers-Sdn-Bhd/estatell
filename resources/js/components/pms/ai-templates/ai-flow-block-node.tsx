import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Lock } from 'lucide-react';
import { AiBlockFrame } from '@/components/pms/ai-templates/ai-block-frame';
import { exitLabels } from '@/components/pms/ai-templates/ai-flow-blocks';

import { AiToolIcon } from '@/components/pms/ai-templates/ai-tool-icon';
import { StatusBadge } from '@/components/pms/status-badge';
import { useZoomedOutText } from '@/components/pms/ai-templates/use-zoomed-out-text';
import { cn } from '@/lib/utils';

export type AiFlowBlockNode = Node<
    {
        block: App.Data.AiAssistant.AiRuleBlockCanvasData;
        isLocked: boolean;
        /** A From template rule on a property: shown, not changed. */
        frozen?: boolean;
        /** From template, Property copy or Property only, on a property rule's first block only. */
        source: App.Data.Shared.BadgeData | null;
        exits: string[];
        /** A NEED block's details: the TOOL's after it first, then its own. */
        details: string[];
    },
    'block'
>;

/**
 * One block on the AI template canvas: its kind, its name and the start of its wording, a TOOL's code name, or what a
 * NEED asks for.
 */
export function AiFlowBlockNodeView({
    data,
    selected,
}: NodeProps<AiFlowBlockNode>) {
    const { block, isLocked, frozen, source, exits, details } = data;
    const isZoomedOut = useZoomedOutText() !== null;

    return (
        <AiBlockFrame
            kind={block.kind}
            label={block.kindLabel}
            name={block.name || block.kindLabel}
            selected={selected}
            frozen={frozen}
            className="h-30 w-72"
            badge={
                source ? (
                    <StatusBadge
                        status={source}
                        icon={isLocked ? Lock : undefined}
                    />
                ) : (
                    isLocked && (
                        <Lock aria-label="Locked rule" className="size-3.5" />
                    )
                )
            }
            handles={
                <>
                    <Handle type="target" position={Position.Left} />
                    {exits.map((exit, index) => (
                        <Handle
                            key={exit}
                            id={exit}
                            type="source"
                            position={Position.Right}
                            style={{
                                top: `${((index + 1) / (exits.length + 1)) * 100}%`,
                            }}
                        >
                            {exitLabels[exit] && !isZoomedOut && (
                                <span className="pointer-events-none absolute left-3 -translate-y-1/2 text-sm text-muted-foreground">
                                    {exitLabels[exit]}
                                </span>
                            )}
                        </Handle>
                    ))}
                </>
            }
        >
            <div className="truncate text-base font-medium">{block.name}</div>
            {block.kind === 'tool' ? (
                <p className="flex min-w-0 items-center gap-1.5 text-sm text-muted-foreground">
                    <AiToolIcon tool={block.tool} size="sm" />
                    <span className={cn('truncate', block.tool && 'font-mono')}>
                        {block.tool ?? 'Not set'}
                    </span>
                </p>
            ) : block.kind === 'need' ? (
                <p className="line-clamp-2 text-sm text-muted-foreground">
                    {details.length > 0
                        ? `Asks for ${details.join(', ')}`
                        : 'Nothing to ask yet'}
                </p>
            ) : (
                block.wording && (
                    <p className="line-clamp-2 text-sm text-muted-foreground">
                        {block.wording}
                    </p>
                )
            )}
        </AiBlockFrame>
    );
}
