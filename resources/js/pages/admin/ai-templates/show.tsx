import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AiRulesEditor } from '@/components/pms/ai-templates/ai-rules-editor';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { dashboard } from '@/routes/admin';
import {
    index,
    linePreview,
    publish as publishRoute,
    show,
} from '@/routes/admin/ai-templates';
import { update as saveDraft } from '@/routes/admin/ai-templates/draft';

type Template = App.Data.AiAssistant.AiTemplateCanvasData;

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

export default function AiTemplateShow({ template }: { template: Template }) {
    const [fullScreen, setFullScreen] = useState(false);

    return (
        <>
            <Head title={template.name} />
            {/* A new save, or someone else's, starts the editor again from the server's rules. */}
            <AiRulesEditor
                key={template.draftUpdatedAt ?? 'live'}
                savedRules={template.rules}
                draftUpdatedAt={template.draftUpdatedAt}
                tools={template.tools}
                title={template.name}
                back={{ href: index(), label: 'AI templates' }}
                describe={(dirty) => versionState(template, dirty)}
                canPublish={template.showsDraft}
                publish={{
                    url: publishRoute.url(template.id),
                    title: `Publish ${template.name} v${(template.liveNumber ?? 0) + 1}?`,
                    description: publishImpact(template),
                    warnings: template.testWarnings,
                }}
                saveUrl={saveDraft.url(template.id)}
                previewUrl={linePreview.url(template.id)}
                fullScreen={fullScreen}
                onFullScreenChange={setFullScreen}
                wrapBody={(content) => (
                    <AiTemplateTabs templateId={template.id} activeTab="flow">
                        {content}
                    </AiTemplateTabs>
                )}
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
