import { Background, Controls, ReactFlow } from '@xyflow/react';
import type { Edge } from '@xyflow/react';
import '@xyflow/react/style.css';
import { useEffect, useMemo, useState } from 'react';
import type { AiFlowBlockNode } from '@/components/pms/ai-templates/ai-flow-block-node';
import { AiFlowBlockNodeView } from '@/components/pms/ai-templates/ai-flow-block-node';
import { exitsFor } from '@/components/pms/ai-templates/ai-flow-blocks';
import { useAppearance } from '@/hooks/use-appearance';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

const nodeTypes = { block: AiFlowBlockNodeView };

/** The gap between the top-left block and the canvas edge when the canvas opens. */
const START_GAP = 24;

function toNodes(
    rules: Rule[],
    pickedBlockId: number | null,
): AiFlowBlockNode[] {
    return rules.flatMap((rule) =>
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
                        .filter((arrow) => arrow.fromBlockId === block.id)
                        .map((arrow) => arrow.exit),
                ),
            },
        })),
    );
}

/**
 * The rules of one AI template version as blocks and arrows, at their saved positions. A click picks a block for the
 * side panel, and a drag moves it; the new position is reported when the block is dropped. It opens at 100% from the
 * top-left block. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function AiFlowCanvas({
    rules,
    pickedBlockId,
    onPick,
    onMove,
}: {
    rules: Rule[];
    pickedBlockId: number | null;
    onPick: (blockId: number | null) => void;
    onMove: (blockId: number, x: number, y: number) => void;
}) {
    const { resolvedAppearance } = useAppearance();
    const [nodes, setNodes] = useState(() => toNodes(rules, pickedBlockId));

    // The rules are the truth; the local nodes only carry a block while it is dragged.
    useEffect(() => {
        setNodes(toNodes(rules, pickedBlockId));
    }, [rules, pickedBlockId]);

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

    /** Opens at 100% with the top-left block in view, so the text is readable. Fit view is one click away. */
    const [startViewport] = useState(() => {
        const blocks = rules.flatMap((rule) => rule.blocks);
        const minX = Math.min(...blocks.map((block) => block.x));
        const minY = Math.min(...blocks.map((block) => block.y));

        return {
            x: START_GAP - (Number.isFinite(minX) ? minX : 0),
            y: START_GAP - (Number.isFinite(minY) ? minY : 0),
            zoom: 1,
        };
    });

    return (
        <ReactFlow
            nodes={nodes}
            edges={edges}
            nodeTypes={nodeTypes}
            nodesConnectable={false}
            edgesFocusable={false}
            deleteKeyCode={null}
            forceColorMode={resolvedAppearance}
            onNodesChange={(changes) =>
                setNodes((current) => changes.applyTo(current))
            }
            onNodeClick={(_, node) => onPick(Number(node.id))}
            onNodeDragStop={(_, node) =>
                onMove(
                    Number(node.id),
                    Math.round(node.position.x),
                    Math.round(node.position.y),
                )
            }
            onPaneClick={() => onPick(null)}
            defaultViewport={startViewport}
            minZoom={0.2}
        >
            <Background />
            <Controls showInteractive={false} />
        </ReactFlow>
    );
}
