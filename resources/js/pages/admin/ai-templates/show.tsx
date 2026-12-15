import { Head, router } from '@inertiajs/react';
import { CircleAlert, Rocket, Save } from 'lucide-react';
import { useMemo, useState } from 'react';
import { AiAddList } from '@/components/pms/ai-templates/ai-add-list';
import { AiBlockPanel } from '@/components/pms/ai-templates/ai-block-panel';
import { AiFlowCanvas } from '@/components/pms/ai-templates/ai-flow-canvas';
import type {
    EditResult,
    Picked,
} from '@/components/pms/ai-templates/ai-flow-edit';
import {
    addAfter,
    addAfterRefusal,
    addRule,
    changeTool,
    connect,
    deleteArrow,
    deleteBlock,
    deleteRule,
    ruleDeletedWith,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { ruleLabel } from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { toRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { AiTriggerPanel } from '@/components/pms/ai-templates/ai-trigger-panel';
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

/** What a publish problem is about: a rule opens its trigger's panel on its row, a block opens its own. */
function problemTarget(rules: Rule[], key: string): Picked | null {
    const id = Number(key.replace(/^(rule|block)_/, ''));

    if (!key.startsWith('rule_')) {
        return { type: 'block', blockId: id };
    }

    const rule = rules.find((candidate) => candidate.id === id);

    return rule
        ? {
              type: 'trigger',
              trigger: rule.trigger as Trigger,
              ruleKey: rule.key,
          }
        : null;
}

function AiTemplateEditor({ template }: { template: Template }) {
    const savedRules = template.rules;
    const [rules, setRules] = useState(savedRules);
    const [picked, setPicked] = useState<Picked | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [savedFirst, setSavedFirst] = useState<string | null>(null);
    const [ruleToDelete, setRuleToDelete] = useState<Rule | null>(null);
    const [confirmingPublish, setConfirmingPublish] = useState(false);
    const [publishing, setPublishing] = useState(false);
    const [publishProblems, setPublishProblems] = useState<
        { key: string; message: string }[]
    >([]);
    const dirty = useMemo(
        () => JSON.stringify(rules) !== JSON.stringify(savedRules),
        [rules, savedRules],
    );
    const guard = useUnsavedChanges(dirty);

    const pickedBlockId = picked?.type === 'block' ? picked.blockId : null;
    const ruleIndex = rules.findIndex((rule) =>
        rule.blocks.some((block) => block.id === pickedBlockId),
    );
    const pickedRule = ruleIndex === -1 ? null : rules[ruleIndex];
    const blockIndex =
        pickedRule?.blocks.findIndex((block) => block.id === pickedBlockId) ??
        -1;
    const pickedBlock = pickedRule?.blocks[blockIndex] ?? null;

    const pickedArrow =
        rules
            .flatMap((rule) =>
                rule.arrows.map((arrow) => ({
                    arrow,
                    name: (id: number | null) =>
                        id === null
                            ? ruleLabel(rule)
                            : (rule.blocks.find((block) => block.id === id)
                                  ?.name ?? ''),
                })),
            )
            .find(
                ({ arrow }) =>
                    picked?.type === 'arrow' && arrow.id === picked.arrowId,
            ) ?? null;

    /** Applies an edit, or says why it was refused. */
    function apply(result: EditResult) {
        if ('refusal' in result) {
            toast.add({ title: result.refusal, type: 'error' });

            return;
        }

        changeOrder(result.rules);

        if (result.picked) {
            setPicked(result.picked);
        }

        if (result.notice) {
            toast.add({ title: result.notice, type: 'info' });
        }
    }

    /** The errors of a refused save name rules and blocks by their place, so they go when a place may change. */
    function changeOrder(changed: Rule[]) {
        setRules(changed);
        setErrors({});
    }

    function addRuleTo(trigger: Trigger) {
        apply(addRule(rules, trigger, crypto.randomUUID()));
    }

    function changeRule(key: string, changes: Partial<Rule>) {
        setRules((current) =>
            current.map((rule) =>
                rule.key === key ? { ...rule, ...changes } : rule,
            ),
        );
    }

    /** Delete or Backspace on the canvas, or a Delete button. A rule goes with its last block, after a confirm. */
    function remove(blockIds: number[], arrowIds: number[]) {
        const blockId = blockIds[0];

        if (blockId === undefined && arrowIds.length === 0) {
            return;
        }

        if (blockId === undefined) {
            changeOrder(arrowIds.reduce(deleteArrow, rules));
            setPicked(null);

            return;
        }

        const goesToo = ruleDeletedWith(rules, blockId);

        if (goesToo) {
            setRuleToDelete(goesToo);

            return;
        }

        changeOrder(deleteBlock(rules, blockId));
        setPicked(null);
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
                            key,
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
                                <li key={problem.key}>
                                    <Button
                                        variant="link"
                                        className="h-auto p-0 text-left whitespace-normal"
                                        onClick={() =>
                                            setPicked(
                                                problemTarget(
                                                    rules,
                                                    problem.key,
                                                ),
                                            )
                                        }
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
                        addAfterRefusal={addAfterRefusal(rules, picked)}
                        onAdd={(kind) => apply(addAfter(rules, picked, kind))}
                    />
                    <div className="min-w-0 flex-1">
                        <AiFlowCanvas
                            rules={rules}
                            picked={picked}
                            tools={template.tools}
                            onPick={setPicked}
                            onAdd={(trigger, ruleKey) =>
                                ruleKey === null
                                    ? addRuleTo(trigger)
                                    : apply(
                                          addAfter(
                                              rules,
                                              {
                                                  type: 'trigger',
                                                  trigger,
                                                  ruleKey,
                                              },
                                              'step',
                                          ),
                                      )
                            }
                            onConnect={(start, to) =>
                                apply(connect(rules, start, to))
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
                    {picked?.type === 'trigger' ? (
                        <AiTriggerPanel
                            key={picked.trigger}
                            trigger={picked.trigger}
                            rules={rules}
                            savedRules={savedRules}
                            pickedRuleKey={picked.ruleKey}
                            previewUrl={linePreview.url(template.id)}
                            errorsFor={(rule) => ({
                                rule: errors[`rules.${rules.indexOf(rule)}`],
                                question:
                                    errors[
                                        `rules.${rules.indexOf(rule)}.question`
                                    ],
                            })}
                            onPickRule={(ruleKey) =>
                                picked.ruleKey !== ruleKey &&
                                setPicked({ ...picked, ruleKey })
                            }
                            onAdd={() => addRuleTo(picked.trigger)}
                            onChange={changeRule}
                            onDelete={setRuleToDelete}
                        />
                    ) : (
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
                                wording:
                                    errors[
                                        `rules.${ruleIndex}.blocks.${blockIndex}.wording`
                                    ],
                                tool: errors[
                                    `rules.${ruleIndex}.blocks.${blockIndex}.tool`
                                ],
                                needs: Object.entries(errors).find(([key]) =>
                                    key.startsWith(
                                        `rules.${ruleIndex}.blocks.${blockIndex}.needs.`,
                                    ),
                                )?.[1],
                            }}
                            tools={template.tools}
                            onToolChange={(value) => {
                                const tool = template.tools.find(
                                    (option) => option.value === value,
                                );

                                if (tool && pickedBlockId !== null) {
                                    apply(
                                        changeTool(
                                            rules,
                                            pickedBlockId,
                                            tool,
                                            template.tools,
                                        ),
                                    );
                                }
                            }}
                            onBlockChange={(changes) =>
                                pickedBlockId !== null &&
                                setRules((current) =>
                                    withBlock(
                                        current,
                                        pickedBlockId,
                                        (block) => ({ ...block, ...changes }),
                                    ),
                                )
                            }
                            onDelete={() =>
                                pickedBlockId !== null &&
                                remove([pickedBlockId], [])
                            }
                            arrow={
                                pickedArrow && {
                                    from: pickedArrow.name(
                                        pickedArrow.arrow.fromBlockId,
                                    ),
                                    exit: pickedArrow.arrow.exit,
                                    to: pickedArrow.name(
                                        pickedArrow.arrow.toBlockId,
                                    ),
                                }
                            }
                            onDeleteArrow={() =>
                                pickedArrow !== null &&
                                remove([], [pickedArrow.arrow.id])
                            }
                        />
                    )}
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
                                Delete the rule "{ruleLabel(ruleToDelete)}"?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {ruleToDelete.blocks.length === 0
                                    ? 'It is'
                                    : ruleToDelete.blocks.length === 1
                                      ? 'Its 1 block is'
                                      : `Its ${ruleToDelete.blocks.length} blocks are`}{' '}
                                removed from the draft. Guests keep the live
                                rules until you publish.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                variant="destructive"
                                onClick={() => {
                                    changeOrder(
                                        deleteRule(rules, ruleToDelete.key),
                                    );
                                    setPicked({
                                        type: 'trigger',
                                        trigger:
                                            ruleToDelete.trigger as Trigger,
                                        ruleKey: null,
                                    });
                                    setRuleToDelete(null);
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
