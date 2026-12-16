import { Background, Controls, MarkerType, ReactFlow } from '@xyflow/react';
import type { Edge, ReactFlowInstance } from '@xyflow/react';
import '@xyflow/react/style.css';
import { useEffect, useMemo, useRef, useState } from 'react';
import type { AiFlowAddNode } from '@/components/pms/ai-templates/ai-flow-add-node';
import { AiFlowAddNodeView } from '@/components/pms/ai-templates/ai-flow-add-node';
import type { AiFlowBlockNode } from '@/components/pms/ai-templates/ai-flow-block-node';
import { AiFlowBlockNodeView } from '@/components/pms/ai-templates/ai-flow-block-node';
import type {
    ArrowStart,
    Picked,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { needToolDetails } from '@/components/pms/ai-templates/ai-flow-edit';
import { exitsFor } from '@/components/pms/ai-templates/ai-flow-blocks';
import type { AiFlowStartEdge } from '@/components/pms/ai-templates/ai-flow-start-edge';
import { AiFlowStartEdgeView } from '@/components/pms/ai-templates/ai-flow-start-edge';
import type { AiFlowTriggerNode } from '@/components/pms/ai-templates/ai-flow-trigger-node';
import { AiFlowTriggerNodeView } from '@/components/pms/ai-templates/ai-flow-trigger-node';
import {
    addSpots,
    firstBlock,
    ruleLabel,
    rulesOf,
    TRIGGER_HEIGHT,
    TRIGGER_X,
    triggerMiddles,
    triggers,
} from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { useAppearance } from '@/hooks/use-appearance';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Tool = App.Data.AiAssistant.AiToolOptionData;

const nodeTypes = {
    block: AiFlowBlockNodeView,
    trigger: AiFlowTriggerNodeView,
    add: AiFlowAddNodeView,
};

const edgeTypes = { start: AiFlowStartEdgeView };

const arrowhead = { type: MarkerType.ArrowClosed };

type CanvasNode = AiFlowBlockNode | AiFlowTriggerNode | AiFlowAddNode;

type CanvasEdge = Edge | AiFlowStartEdge;

const dashed = { strokeDasharray: '6 4' };

/** The dashed lines from the triggers to their add boxes. */
const addEdges: CanvasEdge[] = triggers.map((trigger) => ({
    id: `add-${trigger}`,
    source: trigger,
    sourceHandle: 'start',
    target: `add-${trigger}`,
    selectable: false,
    focusable: false,
    deletable: false,
    style: dashed,
}));

/** The gap between the trigger boxes and the canvas edge when the canvas opens. */
const START_GAP = 24;

function toNodes(
    rules: Rule[],
    picked: Picked | null,
    tools: Tool[],
    readOnly: boolean,
    isFrozen: (rule: Rule) => boolean,
): CanvasNode[] {
    const middles = triggerMiddles(rules);
    const spots = addSpots(rules);
    const triggerNodes = triggers.map((trigger) => {
        return {
            id: trigger,
            type: 'trigger' as const,
            position: {
                x: TRIGGER_X,
                y: middles[trigger] - TRIGGER_HEIGHT / 2,
            },
            selected: picked?.type === 'trigger' && picked.trigger === trigger,
            draggable: false,
            deletable: false,
            data: {
                trigger,
                ruleCount: rulesOf(rules, trigger).length,
            },
        };
    });
    const blockNodes = rules.flatMap((rule) => {
        const frozen = isFrozen(rule);

        return rule.blocks.map((block) => ({
            id: String(block.id),
            type: 'block' as const,
            position: { x: block.x, y: block.y },
            selected: picked?.type === 'block' && picked.blockId === block.id,
            draggable: !readOnly && !frozen,
            deletable: !readOnly && !frozen,
            connectable: !frozen,
            data: {
                block,
                isLocked: rule.isLocked,
                frozen,
                source: block.id === firstBlock(rule)?.id ? rule.source : null,
                exits: exitsFor(
                    block.exits,
                    rule.arrows
                        .filter((arrow) => arrow.fromBlockId === block.id)
                        .map((arrow) => arrow.exit),
                ),
                details:
                    block.kind === 'need'
                        ? [
                              ...needToolDetails(rule, block, tools).details,
                              ...block.needs.filter(
                                  (need) => need.trim() !== '',
                              ),
                          ]
                        : [],
            },
        }));
    });

    const addBox = {
        type: 'add' as const,
        draggable: false,
        deletable: false,
        selectable: false,
        focusable: false,
    };
    const addNodes = triggers.map((trigger) => ({
        ...addBox,
        id: `add-${trigger}`,
        position: spots[trigger],
        data: { trigger, ruleKey: null },
    }));
    const addStepNodes = rules
        .filter((rule) => !firstBlock(rule))
        .map((rule) => ({
            ...addBox,
            id: `add-step-${rule.key}`,
            position: spots.steps[rule.key],
            data: { trigger: rule.trigger as Trigger, ruleKey: rule.key },
        }));

    return readOnly
        ? [...triggerNodes, ...blockNodes]
        : [...triggerNodes, ...blockNodes, ...addNodes, ...addStepNodes];
}

/**
 * The rules of one AI template version: the two fixed triggers with their add boxes, and the blocks and arrows at their
 * saved positions. A click picks a trigger or a block for the side panel, or adds a rule on an add box. A drag moves a
 * block, and a drag from an exit to a block draws an arrow. The page applies every change, so the rules stay the truth.
 * It opens at 100% on the ALWAYS box. `readOnly` (a property's AI rules tab) keeps only picking: no add boxes, no
 * dragging, no arrows to draw and no Delete. See docs/35-ai-assistant/08-ai-templates-admin.md#the-canvas.
 */
export function AiFlowCanvas({
    rules,
    picked,
    tools,
    readOnly = false,
    isFrozen = () => false,
    onPick,
    onAdd,
    onMove,
    onConnect,
    onDelete,
}: {
    rules: Rule[];
    picked: Picked | null;
    /** The tools a TOOL block may call, for the details a NEED block shows. */
    tools: Tool[];
    readOnly?: boolean;
    /** A frozen rule (From template on a property) cannot be moved, connected or deleted. */
    isFrozen?: (rule: Rule) => boolean;
    onPick: (picked: Picked | null) => void;
    /** A click on a dashed box: a first Step for this rule, or a new rule when the key is null. */
    onAdd?: (trigger: Trigger, ruleKey: string | null) => void;
    onMove?: (blockId: number, x: number, y: number) => void;
    onConnect?: (start: ArrowStart, toBlockId: number) => void;
    /** Delete or Backspace on the picked block or arrow. The page decides; the canvas deletes nothing itself. */
    onDelete?: (blockIds: number[], arrowIds: number[]) => void;
}) {
    const { resolvedAppearance } = useAppearance();
    const [nodes, setNodes] = useState(() =>
        toNodes(rules, picked, tools, readOnly, isFrozen),
    );

    // The rules are the truth; the local nodes only carry a block while it is dragged.
    useEffect(() => {
        setNodes(toNodes(rules, picked, tools, readOnly, isFrozen));
    }, [rules, picked, tools, readOnly, isFrozen]);

    const edges = useMemo<CanvasEdge[]>(
        () => [
            ...(readOnly ? [] : addEdges),
            ...rules.flatMap((rule) => {
                /** An arrow from a trigger can be moved, but a rule is deleted only from its trigger panel. */
                const start = {
                    type: 'start' as const,
                    source: rule.trigger,
                    sourceHandle: 'start',
                    deletable: false,
                    selected:
                        picked?.type === 'trigger' &&
                        picked.ruleKey === rule.key,
                    data: {
                        ruleKey: rule.key,
                        question:
                            rule.trigger === 'when' ? ruleLabel(rule) : null,
                    },
                };
                const arrows = rule.arrows.map((arrow) =>
                    arrow.fromBlockId === null
                        ? {
                              ...start,
                              id: String(arrow.id),
                              target: String(arrow.toBlockId),
                              markerEnd: arrowhead,
                          }
                        : {
                              id: String(arrow.id),
                              source: String(arrow.fromBlockId),
                              sourceHandle: arrow.exit,
                              target: String(arrow.toBlockId),
                              markerEnd: arrowhead,
                              selected:
                                  picked?.type === 'arrow' &&
                                  picked.arrowId === arrow.id,
                          },
                );

                return firstBlock(rule) || readOnly
                    ? arrows
                    : [
                          ...arrows,
                          {
                              ...start,
                              id: `add-step-${rule.key}`,
                              target: `add-step-${rule.key}`,
                              style: dashed,
                          },
                      ];
            }),
        ],
        [rules, picked, readOnly],
    );

    const frame = useRef<HTMLDivElement>(null);
    const [flow, setFlow] = useState<ReactFlowInstance<
        CanvasNode,
        CanvasEdge
    > | null>(null);
    const ruleKeys = useRef(new Set(rules.map((rule) => rule.key)));

    // A new rule goes under the others, often out of view, so the canvas moves to it.
    useEffect(() => {
        const added = rules.find((rule) => !ruleKeys.current.has(rule.key));
        const block = added && firstBlock(added);

        ruleKeys.current = new Set(rules.map((rule) => rule.key));

        if (flow && block) {
            void flow.setCenter(block.x, block.y, {
                zoom: flow.getZoom(),
                duration: 300,
            });
        }
    }, [rules, flow]);

    /** Opens at 100% with the ALWAYS box at the left, halfway down. Fit view is one click away. */
    function open(instance: ReactFlowInstance<CanvasNode, CanvasEdge>) {
        setFlow(instance);
        void instance.setViewport({
            x: START_GAP - TRIGGER_X,
            y:
                (frame.current?.clientHeight ?? 0) / 2 -
                triggerMiddles(rules).always,
            zoom: 1,
        });
    }

    /** An arrow from a trigger stands for its rule, so it opens that rule's row. */
    function pickEdge(edge: CanvasEdge) {
        const rule = rules.find(
            (candidate) => candidate.key === edge.data?.ruleKey,
        );

        onPick(
            rule
                ? {
                      type: 'trigger',
                      trigger: rule.trigger as Trigger,
                      ruleKey: rule.key,
                  }
                : { type: 'arrow', arrowId: Number(edge.id) },
        );
    }

    return (
        <div ref={frame} className="size-full">
            <ReactFlow
                nodes={nodes}
                edges={edges}
                nodeTypes={nodeTypes}
                edgeTypes={edgeTypes}
                onInit={open}
                nodesConnectable={!readOnly}
                deleteKeyCode={readOnly ? null : undefined}
                onConnect={(connection) =>
                    connection.sourceHandle !== null &&
                    onConnect?.(
                        connection.source === 'always' ||
                            connection.source === 'when'
                            ? { trigger: connection.source }
                            : {
                                  blockId: Number(connection.source),
                                  exit: connection.sourceHandle,
                              },
                        Number(connection.target),
                    )
                }
                onEdgeClick={(_, edge) =>
                    edge.selectable !== false && pickEdge(edge)
                }
                // A raised arrow would cover its own question.
                elevateEdgesOnSelect={false}
                onBeforeDelete={({ nodes: picked, edges: pickedEdges }) => {
                    onDelete?.(
                        picked.map((node) => Number(node.id)),
                        pickedEdges.map((edge) => Number(edge.id)),
                    );

                    return Promise.resolve(false);
                }}
                forceColorMode={resolvedAppearance}
                onNodesChange={(changes) =>
                    setNodes((current) => changes.applyTo(current))
                }
                onNodeClick={(_, node) => {
                    if (node.type === 'add') {
                        onAdd?.(node.data.trigger, node.data.ruleKey);

                        return;
                    }

                    onPick(
                        node.type === 'trigger'
                            ? {
                                  type: 'trigger',
                                  trigger: node.data.trigger,
                                  ruleKey: null,
                              }
                            : { type: 'block', blockId: Number(node.id) },
                    );
                }}
                onNodeDragStop={(_, node) =>
                    onMove?.(
                        Number(node.id),
                        Math.round(node.position.x),
                        Math.round(node.position.y),
                    )
                }
                onPaneClick={() => onPick(null)}
                minZoom={0.2}
            >
                <Background />
                <Controls showInteractive={false} />
            </ReactFlow>
        </div>
    );
}
