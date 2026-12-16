import { router } from '@inertiajs/react';
import { CircleAlert, Rocket, Save, TriangleAlert } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { ComponentProps, ReactNode } from 'react';
import { AiAddList } from '@/components/pms/ai-templates/ai-add-list';
import { AiBlockPanel } from '@/components/pms/ai-templates/ai-block-panel';
import { AiFlowCanvas } from '@/components/pms/ai-templates/ai-flow-canvas';
import type {
    AddableKind,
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
    editableRules,
    frozenRefusal,
    ruleDeletedWith,
} from '@/components/pms/ai-templates/ai-flow-edit';
import { ruleLabel } from '@/components/pms/ai-templates/ai-flow-triggers';
import type { Trigger } from '@/components/pms/ai-templates/ai-flow-triggers';
import { toRulePayload } from '@/components/pms/ai-templates/ai-rule-payload';
import { AiRuleReadPanel } from '@/components/pms/ai-templates/ai-rule-read-panel';
import { AiTriggerPanel } from '@/components/pms/ai-templates/ai-trigger-panel';
import { DiscardChangesDialog } from '@/components/pms/discard-changes-dialog';
import { FullScreenButton } from '@/components/pms/grid/full-screen-button';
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
import { cn } from '@/lib/utils';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;
type Block = App.Data.AiAssistant.AiRuleBlockCanvasData;
type Tool = App.Data.AiAssistant.AiToolOptionData;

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

/**
 * The AI rules editor: the canvas with the ADD list and the side panels, Save draft, Publish with its problems, and the
 * confirms for deleting a rule, discarding edits, publishing, someone else's save and leaving with unsaved changes. The page says what is
 * edited, through the URLs and texts it passes. Give it the draft's `updatedAt` as its `key`, so a new save starts it again
 * from the server's rules. Full screen is a layer over the window (z-40), so dialogs, menus and toasts still show above
 * it, as in the blog editor. See docs/35-ai-assistant/08-ai-templates-admin.md#editing-and-saving.
 */
export function AiRulesEditor({
    savedRules,
    draftUpdatedAt,
    tools,
    title,
    back,
    layout = 'page',
    toolbar,
    notice,
    describe,
    canPublish,
    publish,
    saveUrl,
    previewUrl,
    isFrozen = () => false,
    canLock = true,
    fullScreen,
    onFullScreenChange,
    wrapBody = (content) => content,
}: {
    /** The rules as saved: the draft when there is one, else the live version. */
    savedRules: Rule[];
    /** Sent back on Save and Publish, to catch someone else's save. */
    draftUpdatedAt: string | null;
    /** The tools a TOOL block may call. */
    tools: Tool[];
    /** The page header's title and back link; `layout="page"` only. */
    title?: string;
    back?: ComponentProps<typeof PageHeader>['back'];
    /** `page`: a page of its own with a page header. `tab`: inside a tab, with a toolbar line and no padding. */
    layout?: 'page' | 'tab';
    /** More controls before Save draft and Publish, such as the property's template picker. */
    toolbar?: (dirty: boolean) => ReactNode;
    /** A notice under the header, such as the property's template update. */
    notice?: (dirty: boolean) => ReactNode;
    /** The header line: which version is shown and what guests get. */
    describe: (dirty: boolean) => string;
    /** Whether there is a saved draft to publish. */
    canPublish: boolean;
    /** Where Publish goes and what its confirm says. Without it there is no Publish button. */
    publish?: {
        url: string;
        title: string;
        description: string;
        /** Shown in the confirm. They never block the publish. */
        warnings?: string[];
    };
    saveUrl: string;
    previewUrl: string;
    /** A frozen rule (From template on a property) is shown but changes only on its template. It is not saved. */
    isFrozen?: (rule: Rule) => boolean;
    /** Whether a rule can be locked. A lock means something only on a template. */
    canLock?: boolean;
    /** Held by the page, because a save starts the editor again and must not leave full screen. */
    fullScreen: boolean;
    onFullScreenChange: (fullScreen: boolean) => void;
    /** Wraps the canvas box, for example in the template's tabs. */
    wrapBody?: (content: ReactNode) => ReactNode;
}) {
    const [rules, setRules] = useState(savedRules);
    const [picked, setPicked] = useState<Picked | null>(null);
    const [saving, setSaving] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [savedFirst, setSavedFirst] = useState<string | null>(null);
    const [ruleToDelete, setRuleToDelete] = useState<Rule | null>(null);
    const [confirmingDiscard, setConfirmingDiscard] = useState(false);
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

    useEffect(() => {
        if (!fullScreen) {
            return;
        }

        // On window, so it runs after Base UI's document listener, which prevents the Esc that closes a menu or dialog.
        const leave = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !event.defaultPrevented) {
                onFullScreenChange(false);
            }
        };

        window.addEventListener('keydown', leave);

        return () => window.removeEventListener('keydown', leave);
    }, [fullScreen, onFullScreenChange]);

    const sentRules = editableRules(rules, isFrozen);
    /** A refused save names rules by their place in what was sent, which leaves out the frozen rules. */
    const errorIndex = (rule: Rule) => sentRules.indexOf(rule);

    const pickedBlockId = picked?.type === 'block' ? picked.blockId : null;
    const ruleIndex = rules.findIndex((rule) =>
        rule.blocks.some((block) => block.id === pickedBlockId),
    );
    const pickedRule = ruleIndex === -1 ? null : rules[ruleIndex];
    const blockIndex =
        pickedRule?.blocks.findIndex((block) => block.id === pickedBlockId) ??
        -1;
    const pickedBlock = pickedRule?.blocks[blockIndex] ?? null;
    const sentIndex = pickedRule ? errorIndex(pickedRule) : -1;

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

    /** The rule a pick is in: a block's or an arrow's rule, or a trigger's picked row. */
    function ruleOfPick(pick: Picked | null): string | null {
        if (pick?.type === 'trigger') {
            return pick.ruleKey;
        }

        return (
            rules.find((rule) =>
                pick?.type === 'block'
                    ? rule.blocks.some((block) => block.id === pick.blockId)
                    : rule.arrows.some((arrow) => arrow.id === pick?.arrowId),
            )?.key ?? null
        );
    }

    const pickedFrozenRefusal = frozenRefusal(rules, isFrozen, {
        ruleKeys: [ruleOfPick(picked)],
    });
    const pickedIsFrozen = pickedFrozenRefusal !== null;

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

    function addRuleTo(trigger: Trigger, kind: AddableKind | null) {
        apply(addRule(rules, trigger, crypto.randomUUID(), kind));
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
        // The canvas listens for Delete on the whole page, so `inert` does not stop it.
        if (saving) {
            return;
        }

        const blockId = blockIds[0];
        const refusal = frozenRefusal(rules, isFrozen, { blockIds, arrowIds });

        if (refusal) {
            apply({ refusal });

            return;
        }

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
            saveUrl,
            {
                draft_updated_at: draftUpdatedAt,
                rules: sentRules.map(toRulePayload),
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

    /** Back to the rules as last saved. Nothing is sent. */
    function discard() {
        changeOrder(savedRules);
        setPicked(null);
        setConfirmingDiscard(false);
    }

    function publishDraft() {
        if (!publish) {
            return;
        }

        router.post(
            publish.url,
            { draft_updated_at: draftUpdatedAt },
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

    const actions = (
        <>
            {toolbar?.(dirty)}
            {dirty ? (
                <>
                    <Button
                        variant="outline"
                        onClick={() => setConfirmingDiscard(true)}
                        disabled={saving}
                    >
                        Cancel
                    </Button>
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
                </>
            ) : (
                canPublish &&
                publish && (
                    <Button onClick={() => setConfirmingPublish(true)}>
                        <Rocket data-icon="inline-start" />
                        Publish
                    </Button>
                )
            )}
            <FullScreenButton
                fullScreen={fullScreen}
                onChange={onFullScreenChange}
            />
        </>
    );

    return (
        <div
            className={cn(
                'flex min-h-0 flex-1 flex-col gap-4',
                layout === 'page' && 'p-4',
                // A Workspace panel is not a flex box, so fill its height instead.
                layout === 'tab' && 'h-full',
                // The row of the template's tabs goes, for a taller canvas.
                fullScreen &&
                    'fixed inset-0 z-40 bg-background p-4 [&_div:has(>div>[role=tablist])]:hidden',
            )}
        >
            {layout === 'page' ? (
                <PageHeader
                    back={back}
                    title={title ?? ''}
                    description={describe(dirty)}
                    actions={actions}
                />
            ) : (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-muted-foreground">
                        {describe(dirty)}
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        {actions}
                    </div>
                </div>
            )}

            {notice?.(dirty)}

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

            {wrapBody(
                // A finished save starts the editor again, so an edit made while it runs would be lost.
                <div
                    inert={saving}
                    className="flex min-h-96 flex-1 overflow-hidden rounded-lg border"
                >
                    <AiAddList
                        addAfterRefusal={
                            pickedFrozenRefusal ??
                            addAfterRefusal(rules, picked)
                        }
                        onAdd={(kind) =>
                            apply(
                                pickedFrozenRefusal
                                    ? { refusal: pickedFrozenRefusal }
                                    : addAfter(rules, picked, kind),
                            )
                        }
                    />
                    <div className="min-w-0 flex-1">
                        <AiFlowCanvas
                            rules={rules}
                            picked={picked}
                            tools={tools}
                            isFrozen={isFrozen}
                            onPick={setPicked}
                            onAdd={(trigger, ruleKey, kind) =>
                                ruleKey === null || kind === null
                                    ? addRuleTo(trigger, kind)
                                    : apply(
                                          addAfter(
                                              rules,
                                              {
                                                  type: 'trigger',
                                                  trigger,
                                                  ruleKey,
                                              },
                                              kind,
                                          ),
                                      )
                            }
                            onConnect={(start, to) => {
                                const refusal = frozenRefusal(rules, isFrozen, {
                                    blockIds:
                                        'blockId' in start
                                            ? [start.blockId, to]
                                            : [to],
                                });

                                apply(
                                    refusal
                                        ? { refusal }
                                        : connect(rules, start, to),
                                );
                            }}
                            onDelete={remove}
                            onDeleteRule={(ruleKey) =>
                                setRuleToDelete(
                                    rules.find(
                                        (rule) => rule.key === ruleKey,
                                    ) ?? null,
                                )
                            }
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
                            previewUrl={previewUrl}
                            isFrozen={isFrozen}
                            canLock={canLock}
                            errorsFor={(rule) => ({
                                rule: errors[`rules.${errorIndex(rule)}`],
                                question:
                                    errors[
                                        `rules.${errorIndex(rule)}.question`
                                    ],
                            })}
                            onPickRule={(ruleKey) =>
                                picked.ruleKey !== ruleKey &&
                                setPicked({ ...picked, ruleKey })
                            }
                            onAdd={(kind) => addRuleTo(picked.trigger, kind)}
                            onChange={changeRule}
                            onDelete={setRuleToDelete}
                        />
                    ) : pickedIsFrozen ? (
                        <AiRuleReadPanel
                            rules={rules}
                            picked={picked}
                            onPick={setPicked}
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
                            previewUrl={previewUrl}
                            errors={{
                                rule: errors[`rules.${sentIndex}`],
                                name: errors[
                                    `rules.${sentIndex}.blocks.${blockIndex}.name`
                                ],
                                wording:
                                    errors[
                                        `rules.${sentIndex}.blocks.${blockIndex}.wording`
                                    ],
                                tool: errors[
                                    `rules.${sentIndex}.blocks.${blockIndex}.tool`
                                ],
                                needs: Object.entries(errors).find(([key]) =>
                                    key.startsWith(
                                        `rules.${sentIndex}.blocks.${blockIndex}.needs.`,
                                    ),
                                )?.[1],
                            }}
                            tools={tools}
                            onToolChange={(value) => {
                                const tool = tools.find(
                                    (option) => option.value === value,
                                );

                                if (tool && pickedBlockId !== null) {
                                    apply(
                                        changeTool(
                                            rules,
                                            pickedBlockId,
                                            tool,
                                            tools,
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
                </div>,
            )}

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

            <DiscardChangesDialog
                open={confirmingDiscard}
                onOpenChange={setConfirmingDiscard}
                title="Discard your unsaved changes?"
                onDiscard={discard}
            />

            <AlertDialog
                open={confirmingPublish}
                onOpenChange={(open) => !open && setConfirmingPublish(false)}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{publish?.title}</AlertDialogTitle>
                        <AlertDialogDescription>
                            {publish?.description}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    {publish?.warnings && publish.warnings.length > 0 && (
                        <ul className="flex flex-col gap-1 text-sm text-warning-text">
                            {publish.warnings.map((warning) => (
                                <li key={warning} className="flex gap-2">
                                    <TriangleAlert
                                        aria-hidden
                                        className="mt-0.5 size-4 shrink-0"
                                    />
                                    {warning}
                                </li>
                            ))}
                        </ul>
                    )}
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={publishing}>
                            Cancel
                        </AlertDialogCancel>
                        <Button
                            onClick={publishDraft}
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
