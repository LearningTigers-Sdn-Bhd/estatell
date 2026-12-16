import { router } from '@inertiajs/react';
import { RotateCw, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { AiRulesEditor } from '@/components/pms/ai-templates/ai-rules-editor';
import { PropertyAiRulesVersions } from '@/components/pms/ai-templates/property-ai-rules-versions';
import { PropertyAiTemplateUpdate } from '@/components/pms/ai-templates/property-ai-template-update';
import { EmptyState } from '@/components/pms/empty-state';
import { EnumSelect } from '@/components/pms/enum-select';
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
import {
    linePreview,
    publish,
    rebuild,
} from '@/routes/admin/properties/ai-rules';
import { update as saveDraft } from '@/routes/admin/properties/ai-rules/draft';
import { update as pickTemplate } from '@/routes/admin/properties/ai-rules/template';

type AiRules = App.Data.AiAssistant.PropertyAiRulesData;
type Rule = App.Data.AiAssistant.AiRuleCanvasData;

/** The header line: which version the canvas shows and what guests get. */
function versionState(
    aiRules: AiRules,
    propertyName: string,
    dirty: boolean,
): string {
    if (dirty) {
        return 'Unsaved changes.';
    }

    if (aiRules.buildFailed) {
        return `Rules not updated. Guests still get the old rules.${aiRules.showsDraft ? ' Draft saved.' : ''}`;
    }

    const basedOn =
        aiRules.templateName === null
            ? ''
            : `Based on ${aiRules.templateName} v${aiRules.templateNumber}. `;

    if (!aiRules.showsDraft) {
        return `${basedOn}${propertyName} v${aiRules.liveNumber} is live.`;
    }

    return aiRules.liveNumber === null
        ? `${basedOn}Draft saved. Not published yet, so guests get the Default template's rules.`
        : `${basedOn}Draft saved. Guests still get ${propertyName} v${aiRules.liveNumber}.`;
}

/** "Rules not updated": builds the live rules' lines again. */
function TryAgainButton({ code }: { code: string }) {
    const [processing, setProcessing] = useState(false);

    return (
        <Button
            variant="outline"
            disabled={processing}
            focusableWhenDisabled
            onClick={() =>
                router.post(
                    rebuild.url(code),
                    {},
                    {
                        preserveScroll: true,
                        onStart: () => setProcessing(true),
                        onFinish: () => setProcessing(false),
                    },
                )
            }
        >
            {processing ? (
                <Spinner data-icon="inline-start" />
            ) : (
                <RotateCw data-icon="inline-start" />
            )}
            Try again
        </Button>
    );
}

/** A From template rule on a property changes only on its template. */
function isFromTemplate(rule: Rule): boolean {
    return rule.source?.value === 'from_template';
}

/**
 * The template a property's draft is based on. A change replaces the Property copy rules in the draft, after a confirm;
 * with no template yet there is nothing to replace, so it goes at once. Disabled while the canvas has unsaved changes.
 */
function TemplatePicker({
    code,
    propertyName,
    aiRules,
    disabled = false,
}: {
    code: string;
    propertyName: string;
    aiRules: AiRules;
    disabled?: boolean;
}) {
    const [choice, setChoice] = useState<string | null>(null);
    const [picking, setPicking] = useState(false);
    const chosen = aiRules.templateOptions.find(
        (option) => option.value === choice,
    );

    function pick(templateId: string) {
        router.put(
            pickTemplate.url(code),
            {
                ai_template_id: Number(templateId),
                draft_updated_at: aiRules.draftUpdatedAt,
            },
            {
                preserveScroll: true,
                onStart: () => setPicking(true),
                onFinish: () => {
                    setPicking(false);
                    setChoice(null);
                },
            },
        );
    }

    return (
        <>
            <EnumSelect
                options={aiRules.templateOptions}
                value={
                    aiRules.templateId === null
                        ? undefined
                        : String(aiRules.templateId)
                }
                placeholder="Pick a template"
                aria-label="Template"
                disabled={disabled || picking}
                onValueChange={(value) => {
                    if (!value || value === String(aiRules.templateId)) {
                        return;
                    }

                    if (aiRules.templateId === null) {
                        pick(value);

                        return;
                    }

                    setChoice(value);
                }}
            />

            <AlertDialog
                open={chosen !== undefined}
                onOpenChange={(open) => !open && !picking && setChoice(null)}
            >
                {chosen && (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Change to {chosen.label}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                This replaces the Property copy rules in the
                                draft and keeps {propertyName}'s Property only
                                rules. Guests keep the live rules until you
                                publish.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={picking}>
                                Cancel
                            </AlertDialogCancel>
                            <Button
                                onClick={() => pick(chosen.value)}
                                disabled={picking}
                                focusableWhenDisabled
                            >
                                {picking && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Change
                            </Button>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                )}
            </AlertDialog>
        </>
    );
}

/**
 * The AI rules tab of the admin property page: the rules this property's guests get, edited as a draft. From template
 * rules are shown but frozen; Property copy and Property only rules can be changed. See
 * docs/35-ai-assistant/08-ai-templates-admin.md#property-page.
 */
export function PropertyAiRules({
    aiRules,
    code,
    propertyName,
}: {
    aiRules: AiRules;
    code: string;
    propertyName: string;
}) {
    const [fullScreen, setFullScreen] = useState(false);

    if (aiRules.liveNumber === null && !aiRules.showsDraft) {
        return (
            <EmptyState
                icon={Sparkles}
                title="No rules of its own yet"
                description="Guests get the Default template's live rules. Pick a template to start a draft."
                action={
                    <TemplatePicker
                        code={code}
                        propertyName={propertyName}
                        aiRules={aiRules}
                    />
                }
            />
        );
    }

    return (
        <AiRulesEditor
            // A new save, or someone else's, starts the editor again from the server's rules.
            key={aiRules.draftUpdatedAt ?? 'live'}
            layout="tab"
            savedRules={aiRules.rules}
            draftUpdatedAt={aiRules.draftUpdatedAt}
            tools={aiRules.tools}
            describe={(dirty) => versionState(aiRules, propertyName, dirty)}
            toolbar={(dirty) => (
                <>
                    {aiRules.buildFailed && !dirty && (
                        <TryAgainButton code={code} />
                    )}
                    <PropertyAiRulesVersions
                        code={code}
                        propertyName={propertyName}
                        versions={aiRules.versions}
                        hasDraft={aiRules.showsDraft}
                        disabled={dirty}
                    />
                    <TemplatePicker
                        code={code}
                        propertyName={propertyName}
                        aiRules={aiRules}
                        disabled={dirty}
                    />
                </>
            )}
            notice={(dirty) =>
                aiRules.update && (
                    <PropertyAiTemplateUpdate
                        code={code}
                        propertyName={propertyName}
                        update={aiRules.update}
                        draftUpdatedAt={aiRules.draftUpdatedAt}
                        disabled={dirty}
                    />
                )
            }
            canPublish={aiRules.showsDraft}
            publish={{
                url: publish.url(code),
                title: `Publish ${propertyName} v${(aiRules.liveNumber ?? 0) + 1}?`,
                description:
                    "Guests get these rules on their next message, with the template's From template rules.",
            }}
            saveUrl={saveDraft.url(code)}
            previewUrl={linePreview.url(code)}
            isFrozen={isFromTemplate}
            canLock={false}
            fullScreen={fullScreen}
            onFullScreenChange={setFullScreen}
        />
    );
}
