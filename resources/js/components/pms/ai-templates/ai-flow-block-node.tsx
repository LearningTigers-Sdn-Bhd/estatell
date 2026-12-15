import { Handle, Position } from '@xyflow/react';
import type { Node, NodeProps } from '@xyflow/react';
import { Lock } from 'lucide-react';
import {
    exitLabels,
    isDrawnKind,
} from '@/components/pms/ai-templates/ai-flow-blocks';
import { AiKindIcon } from '@/components/pms/ai-templates/ai-kind-icon';
import { AiToolIcon } from '@/components/pms/ai-templates/ai-tool-icon';
import { cn } from '@/lib/utils';

export type AiFlowBlockNode = Node<
    {
        block: App.Data.AiAssistant.AiRuleBlockCanvasData;
        isLocked: boolean;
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
    const { block, isLocked, exits, details } = data;
    const drawn = isDrawnKind(block.kind);

    return (
        <div
            className={cn(
                'flex min-h-25 w-64 flex-col gap-1 rounded-lg border bg-card p-3 text-card-foreground shadow-xs',
                !drawn && 'border-dashed bg-muted text-muted-foreground',
                selected && 'ring-2 ring-ring',
            )}
        >
            <Handle type="target" position={Position.Left} />
            <div className="flex items-center justify-between gap-2 text-xs font-medium tracking-wide text-muted-foreground uppercase">
                <span className="flex items-center gap-1.5">
                    <AiKindIcon kind={block.kind} />
                    {block.kindLabel}
                </span>
                {isLocked && (
                    <Lock aria-label="Locked rule" className="size-3.5" />
                )}
            </div>
            <div className="truncate text-sm font-medium">{block.name}</div>
            {block.kind === 'tool' ? (
                <p className="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
                    <AiToolIcon tool={block.tool} size="sm" />
                    <span className={cn('truncate', block.tool && 'font-mono')}>
                        {block.tool ?? 'Not set'}
                    </span>
                </p>
            ) : block.kind === 'need' ? (
                <p className="line-clamp-2 text-xs text-muted-foreground">
                    {details.length > 0
                        ? `Asks for ${details.join(', ')}`
                        : 'Nothing to ask yet'}
                </p>
            ) : drawn ? (
                block.wording && (
                    <p className="line-clamp-2 text-xs text-muted-foreground">
                        {block.wording}
                    </p>
                )
            ) : (
                <p className="text-xs">Shown in a later step</p>
            )}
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
                    {exitLabels[exit] && (
                        <span className="pointer-events-none absolute left-3 -translate-y-1/2 text-xs text-muted-foreground">
                            {exitLabels[exit]}
                        </span>
                    )}
                </Handle>
            ))}
        </div>
    );
}
