import { BaseEdge, EdgeLabelRenderer, getBezierPath } from '@xyflow/react';
import type { Edge, EdgeProps } from '@xyflow/react';

/** `question` is the label of an arrow from WHEN; an arrow from ALWAYS has none, as its block shows the name. */
export type AiFlowStartEdge = Edge<
    { ruleKey: string; question: string | null },
    'start'
>;

/** How far the question ends before the block, so the arrowhead stays in view. */
const LABEL_GAP = 20;

/**
 * The curved arrow from a trigger to the first block of one rule. The question sits near the block, where the arrows
 * have spread out. A click on it goes through to the arrow.
 */
export function AiFlowStartEdgeView({
    id,
    data,
    markerEnd,
    style,
    ...position
}: EdgeProps<AiFlowStartEdge>) {
    const [path] = getBezierPath(position);

    return (
        <>
            <BaseEdge id={id} path={path} markerEnd={markerEnd} style={style} />
            {data?.question && (
                <EdgeLabelRenderer>
                    <div
                        className="pointer-events-none absolute max-w-48 truncate rounded-md border bg-background px-2 py-0.5 text-xs text-foreground"
                        style={{
                            transform: `translate(-100%, -50%) translate(${position.targetX - LABEL_GAP}px, ${position.targetY}px)`,
                        }}
                    >
                        {data.question}
                    </div>
                </EdgeLabelRenderer>
            )}
        </>
    );
}
