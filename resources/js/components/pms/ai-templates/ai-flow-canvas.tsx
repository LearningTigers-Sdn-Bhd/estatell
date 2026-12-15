import { Background, Controls, ReactFlow } from '@xyflow/react';
import type { Edge } from '@xyflow/react';
import '@xyflow/react/style.css';
import { useMemo } from 'react';
import type { AiFlowBlockNode } from '@/components/pms/ai-templates/ai-flow-block-node';
import { AiFlowBlockNodeView } from '@/components/pms/ai-templates/ai-flow-block-node';
import { exitsFor } from '@/components/pms/ai-templates/ai-flow-blocks';
import { useAppearance } from '@/hooks/use-appearance';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

const nodeTypes = { block: AiFlowBlockNodeView };

/**
 * The rules of one AI template version as blocks and arrows, at their saved positions. Read only: a click picks a
 * block for the side panel. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function AiFlowCanvas({
    rules,
    pickedBlockId,
    onPick,
}: {
    rules: Rule[];
    pickedBlockId: number | null;
    onPick: (blockId: number | null) => void;
}) {
    const { resolvedAppearance } = useAppearance();

    const nodes = useMemo<AiFlowBlockNode[]>(
        () =>
            rules.flatMap((rule) =>
                rule.blocks.map((block) => ({
                    id: String(block.id),
                    type: 'block' as const,
                    position: { x: block.x, y: block.y },
                    selected: block.id === pickedBlockId,
                    data: {
                        block,
                        isLocked: rule.isLocked,
                        exits: exitsFor(
                            block.kind,
                            rule.arrows
                                .filter(
                                    (arrow) => arrow.fromBlockId === block.id,
                                )
                                .map((arrow) => arrow.exit),
                        ),
                    },
                })),
            ),
        [rules, pickedBlockId],
    );

    const edges = useMemo<Edge[]>(
        () =>
            rules.flatMap((rule) =>
                rule.arrows.map((arrow) => ({
                    id: String(arrow.id),
                    source: String(arrow.fromBlockId),
                    sourceHandle: arrow.exit,
                    target: String(arrow.toBlockId),
                })),
            ),
        [rules],
    );

    return (
        <ReactFlow
            nodes={nodes}
            edges={edges}
            nodeTypes={nodeTypes}
            nodesDraggable={false}
            nodesConnectable={false}
            edgesFocusable={false}
            forceColorMode={resolvedAppearance}
            onNodeClick={(_, node) => onPick(Number(node.id))}
            onPaneClick={() => onPick(null)}
            fitView
            minZoom={0.2}
        >
            <Background />
            <Controls showInteractive={false} />
        </ReactFlow>
    );
}
