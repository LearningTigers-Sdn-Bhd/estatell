import { Head, router } from '@inertiajs/react';
import { CircleAlert, Rocket, Save, Workflow } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AiAddList } from '@/components/pms/ai-templates/ai-add-list';
import { AiBlockPanel } from '@/components/pms/ai-templates/ai-block-panel';
import { AiFlowCanvas } from '@/components/pms/ai-templates/ai-flow-canvas';
import type {
    AddableKind,
    EditResult,
} from '@/components/pms/ai-templates/ai-flow-edit';
import {
    addAfter,
    addAfterRefusal,
    addRule,
    connect,
    deleteArrow,
    deleteBlock,
    deleteRule,
} from '@/components/pms/ai-templates/ai-flow-edit';
import {
    isStartBlock,
    toCanvasRules,
    toRulePayload,
} from '@/components/pms/ai-templates/ai-rule-payload';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { toast } from '@/components/ui/toast';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { dashboard } from '@/routes/admin';
import {
    index,
    linePreview,
    publish as publishRoute,
    show,
} from '@/routes/admin/ai-templates';
import { update as saveDraft } from '@/routes/admin/ai-templates/draft';

type Template = App.Data.AiAssistant.AiTemplateCanvasData;
type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;

/** The header line: which version the canvas shows and what guests get. */
function versionState(template: Template, dirty: boolean): string {
    if (dirty) {
        return 'Unsaved changes.';
    }

    if (template.liveNumber === null) {
        return 'Draft saved. Not published yet, so no property can use it.';
    }

    if (template.showsDraft) {
        return `Draft saved. Guests still get v${template.liveNumber}.`;
    }

    return `v${template.liveNumber} is live.`;
}

/** What a publish reaches, for the confirm. */
function publishImpact(template: Template): string {
    if (template.propertyCount === 0) {
        return 'No property uses this template yet.';
    }

    const properties =
        template.propertyCount === 1
            ? '1 property'
            : `${template.propertyCount} properties`;
    const rest =
        'The other changes wait until you apply them to each property.';

    if (template.lockedChanges === 0) {
        return `No locked rule changes for the ${properties} on it. ${rest}`;
    }

    const rules =
        template.lockedChanges === 1
            ? '1 locked rule changes'
            : `${template.lockedChanges} locked rules change`;

    return `${rules} now for ${properties}. ${rest}`;
}

/** Changes one block of the rules, wherever it is. */
function withBlock(
    rules: Rule[],
    blockId: number,
    change: (block: Block) => Block,
): Rule[] {
    return rules.map((rule) =>
        rule.blocks.some((block) => block.id === blockId)
            ? {
                  ...rule,
                  blocks: rule.blocks.map((block) =>
                      block.id === blockId ? change(block) : block,
                  ),
              }
            : rule,
    );
}

/** The start box of a saved rule, which a problem of the rule itself picks. */
function startBlockIdOf(rules: Rule[], ruleId: number): number {
    const rule = rules.find((candidate) => candidate.id === ruleId);

    return rule?.blocks.find(isStartBlock)?.id ?? 0;
}

function AiTemplateEditor({ template }: { template: Template }) {
    const savedRules = useMemo(
        () => toCanvasRules(template.rules),
        [template.rules],
    );
    const [rules, setRules] = useState(savedRules);
    const [pickedBlockId, setPickedBlockId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [savedFirst, setSavedFirst] = useState<string | null>(null);
    const [pickedArrowId, setPickedArrowId] = useState<number | null>(null);
    const [ruleToDelete, setRuleToDelete] = useState<Rule | null>(null);
    const [confirmingPublish, setConfirmingPublish] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [publishProblems, setPublishProblems] = useState<
        { blockId: number; message: string }[]
    >([]);
    const dirty = useMemo(
        () => JSON.stringify(rules) !== JSON.stringify(savedRules),
        [rules, savedRules],
    );
    const guard = useUnsavedChanges(dirty);

    const ruleIndex = rules.findIndex((rule) =>
        rule.blocks.some((block) => block.id === pickedBlockId),
    );
    const pickedRule = ruleIndex === -1 ? null : rules[ruleIndex];
    const pickedBlock =
        pickedRule?.blocks.find((block) => block.id === pickedBlockId) ?? null;
    /** The block's place in the payload, which leaves out the start box. */
    const blockIndex =
        pickedRule?.blocks
            .filter((block) => !isStartBlock(block))
            .findIndex((block) => block.id === pickedBlockId) ?? -1;
    const startPicked = pickedBlock !== null && isStartBlock(pickedBlock);

    const pickedArrow =
        rules
            .flatMap((rule) =>
                rule.arrows.map((arrow) => ({
                    arrow,
                    name: (id: number) =>
                        rule.blocks.find((block) => block.id === id)?.name ??
                        '',
                })),
            )
            .find(({ arrow }) => arrow.id === pickedArrowId) ?? null;

    function pick(blockId: number | null) {
        setPickedBlockId(blockId);
        setPickedArrowId(null);
    }

    function pickArrow(arrowId: number) {
        setPickedArrowId(arrowId);
        setPickedBlockId(null);
    }

    /** Applies an edit, or says why it was refused. */
    function apply(result: EditResult) {
        if ('refusal' in result) {
            toast.add({ title: result.refusal, type: 'error' });

            return;
        }

        setRules(result.rules);

        if (result.pickedBlockId !== undefined) {
            pick(result.pickedBlockId);
        }

        if (result.notice) {
            toast.add({ title: result.notice, type: 'info' });
        }
    }

    function add(kind: AddableKind) {
        apply(
            kind === 'always' || kind === 'when'
                ? addRule(rules, kind, crypto.randomUUID())
                : addAfter(rules, pickedBlockId, kind),
        );
    }

    /** A block that starts its rule takes the whole rule, after a confirm. */
    function remove(blockIds: number[], arrowIds: number[]) {
        const blockId = blockIds[0];

        if (blockId === undefined) {
            setRules((current) => arrowIds.reduce(deleteArrow, current));
            setPickedArrowId(null);

            return;
        }

        const rule = rules.find((candidate) =>
            candidate.blocks.some((block) => block.id === blockId),
        );
        const block = rule?.blocks.find(
            (candidate) => candidate.id === blockId,
        );

        if (!rule || !block) {
            return;
        }

        if (block.kind === 'always' || block.kind === 'when') {
            setRuleToDelete(rule);

            return;
        }

        setRules((current) => deleteBlock(current, blockId));
        pick(null);
    }

    function save() {
        router.put(
            saveDraft.url(template.id),
            {
                draft_updated_at: template.draftUpdatedAt,
                rules: rules.map(toRulePayload),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
                onSuccess: () => setErrors({}),
                onError: (refused) => {
                    if (refused.draft) {
                        setSavedFirst(refused.draft);
                    } else {
                        setErrors(refused);
                    }
                },
            },
        );
    }

    function publish() {
        router.post(
            publishRoute.url(template.id),
            { draft_updated_at: template.draftUpdatedAt },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setPublishing(true),
                onFinish: () => {
                    setPublishing(false);
                    setConfirmingPublish(false);
                },
                onSuccess: () => setPublishProblems([]),
                onError: (refused) => {
                    if (refused.draft) {
                        setSavedFirst(refused.draft);

                        return;
                    }

                    setPublishProblems(
                        Object.entries(refused).map(([key, message]) => ({
                            blockId: key.startsWith('rule_')
                                ? startBlockIdOf(
                                      rules,
                                      Number(key.replace('rule_', '')),
                                  )
                                : Number(key.replace('block_', '')),
                            message,
                        })),
                    );
                },
            },
        );
    }

    const firstError = Object.values(errors)[0];
    const nextNumber = (template.liveNumber ?? 0) + 1;

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
            <PageHeader
                back={{ href: index(), label: 'AI templates' }}
                title={template.name}
                description={versionState(template, dirty)}
                actions={
                    dirty ? (
                        <Button
                            onClick={save}
                            disabled={saving}
                            focusableWhenDisabled
                        >
                            {saving ? (
                                <Spinner data-icon="inline-start" />
                            ) : (
                                <Save data-icon="inline-start" />
                            )}
                            Save draft
                        </Button>
                    ) : (
                        template.showsDraft && (
                            <Button onClick={() => setConfirmingPublish(true)}>
                                <Rocket data-icon="inline-start" />
                                Publish
                            </Button>
                        )
                    )
                }
            />

            {firstError && (
                <Alert variant="destructive">
                    <CircleAlert />
                    <AlertTitle>The draft was not saved</AlertTitle>
                    <AlertDescription>
                        {firstError} Fix it and save again.
                    </AlertDescription>
                </Alert>
            )}

            {publishProblems.length > 0 && (
                <Alert variant="destructive">
                    <CircleAlert />
                    <AlertTitle>Not published. Fix these first:</AlertTitle>
                    <AlertDescription>
                        <ul className="flex flex-col gap-1">
                            {publishProblems.map((problem) => (
                                <li key={problem.blockId}>
                                    <Button
                                        variant="link"
                                        className="h-auto p-0 text-left whitespace-normal"
                                        onClick={() => pick(problem.blockId)}
                                    >
                                        {problem.message}
                                    </Button>
                                </li>
                            ))}
                        </ul>
                    </AlertDescription>
                </Alert>
            )}

            <AiTemplateTabs templateId={template.id} activeTab="flow">
                <div className="flex min-h-96 flex-1 overflow-hidden rounded-lg border">
                    <AiAddList
                        addAfterRefusal={addAfterRefusal(rules, pickedBlockId)}
                        onAdd={add}
                    />
                    {rules.length === 0 ? (
                        <div className="flex min-w-0 flex-1 items-center justify-center">
                            <EmptyState
                                icon={Workflow}
                                title="No rules yet"
                                description="Add an Always or a When block to start the first rule."
                            />
                        </div>
                    ) : (
                        <div className="min-w-0 flex-1">
                            <AiFlowCanvas
                                rules={rules}
                                pickedBlockId={pickedBlockId}
                                pickedArrowId={pickedArrowId}
                                onPick={pick}
                                onPickArrow={pickArrow}
                                onConnect={(from, exit, to) =>
                                    apply(connect(rules, from, exit, to))
                                }
                                onDelete={remove}
                                onMove={(blockId, x, y) =>
                                    setRules((current) =>
                                        withBlock(current, blockId, (block) =>
                                            block.x === x && block.y === y
                                                ? block
                                                : { ...block, x, y },
                                        ),
                                    )
                                }
                            />
                        </div>
                    )}
                    <AiBlockPanel
                        rule={pickedRule}
                        block={pickedBlock}
                        savedRule={
                            savedRules.find(
                                (rule) => rule.key === pickedRule?.key,
                            ) ?? null
                        }
                        previewUrl={linePreview.url(template.id)}
                        errors={{
                            rule: errors[`rules.${ruleIndex}`],
                            name: errors[
                                `rules.${ruleIndex}.blocks.${blockIndex}.name`
                            ],
                            wording: startPicked
                                ? errors[`rules.${ruleIndex}.question`]
                                : errors[
                                      `rules.${ruleIndex}.blocks.${blockIndex}.wording`
                                  ],
                        }}
                        onBlockChange={(changes) =>
                            pickedBlockId !== null &&
                            setRules((current) =>
                                withBlock(current, pickedBlockId, (block) => ({
                                    ...block,
                                    ...changes,
                                })),
                            )
                        }
                        onDelete={() =>
                            pickedBlockId !== null &&
                            remove([pickedBlockId], [])
                        }
                        arrow={
                            pickedArrow && {
                                from: pickedArrow.name(
                                    pickedArrow.arrow.fromBlockId ?? 0,
                                ),
                                exit: pickedArrow.arrow.exit,
                                to: pickedArrow.name(
                                    pickedArrow.arrow.toBlockId,
                                ),
                            }
                        }
                        onDeleteArrow={() =>
                            pickedArrowId !== null &&
                            remove([], [pickedArrowId])
                        }
                        onLockChange={(isLocked) =>
                            setRules((current) =>
                                current.map((rule) =>
                                    rule.key === pickedRule?.key
                                        ? { ...rule, isLocked }
                                        : rule,
                                ),
                            )
                        }
                    />
                </div>
            </AiTemplateTabs>

            <AlertDialog
                open={ruleToDelete !== null}
                onOpenChange={(open) => !open && setRuleToDelete(null)}
            >
                {ruleToDelete && (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Delete the {ruleToDelete.blocks[0]?.name} rule?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                Its {ruleToDelete.blocks.length}{' '}
                                {ruleToDelete.blocks.length === 1
                                    ? 'block is'
                                    : 'blocks are'}{' '}
                                removed from the draft. Guests keep the live
                                rules until you publish.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                variant="destructive"
                                onClick={() => {
                                    setRules((current) =>
                                        deleteRule(current, ruleToDelete.key),
                                    );
                                    setRuleToDelete(null);
                                    pick(null);
                                }}
                            >
                                Delete rule
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                )}
            </AlertDialog>

            <AlertDialog
                open={confirmingPublish}
                onOpenChange={(open) => !open && setConfirmingPublish(false)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Publish {template.name} v{nextNumber}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {publishImpact(template)}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={publishing}>
                            Cancel
                        </AlertDialogCancel>
                        <Button
                            onClick={publish}
                            disabled={publishing}
                            focusableWhenDisabled
                        >
                            {publishing && <Spinner data-icon="inline-start" />}
                            Publish
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={savedFirst !== null}
                onOpenChange={(open) => !open && setSavedFirst(null)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Someone else saved first
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {savedFirst}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Stay here</AlertDialogCancel>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setSavedFirst(null);
                                router.reload();
                            }}
                        >
                            Reload
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog
                open={guard.target !== null}
                onOpenChange={(open) => !open && guard.stay()}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Leave without saving?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Your changes to the draft are lost. Guests keep the
                            rules they have now.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Stay</AlertDialogCancel>
                        <Button variant="destructive" onClick={guard.proceed}>
                            Leave
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </div>
    );
}

export default function AiTemplateShow({ template }: { template: Template }) {
    return (
        <>
            <Head title={template.name} />
            {/* A new save, or someone else's, starts the editor again from the server's rules. */}
            <AiTemplateEditor
                key={template.draftUpdatedAt ?? 'live'}
                template={template}
            />
        </>
    );
}

AiTemplateShow.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.template.name, href: show(props.template.id) },
    ],
    variant: 'fixed' as const,
});
