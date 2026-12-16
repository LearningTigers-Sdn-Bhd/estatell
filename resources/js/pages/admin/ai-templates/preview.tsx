import { Head } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import { useState } from 'react';
import { AiPromptTable } from '@/components/pms/ai-templates/ai-prompt-table';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { PageHeader } from '@/components/pms/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Field, FieldLabel } from '@/components/ui/field';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes/admin';
import { index, preview, show } from '@/routes/admin/ai-templates';

type Template = App.Data.AiAssistant.AiTemplatePreviewData;

/** The header line: which version the preview shows and what guests get. */
function versionState(template: Template): string {
    if (template.liveNumber === null) {
        return 'Shows the draft. Not published yet, so no property can use it.';
    }

    if (template.showsDraft) {
        return `Shows the saved draft. Guests still get v${template.liveNumber}.`;
    }

    return `Shows v${template.liveNumber}, the live version.`;
}

export default function AiTemplatePreview({
    template,
}: {
    template: Template;
}) {
    const [placeValue, setPlaceValue] = useState(
        template.places[0]?.value ?? '',
    );
    const place =
        template.places.find((item) => item.value === placeValue) ??
        template.places[0];
    const items = template.places.map((item) => ({
        value: item.value,
        label: item.label,
    }));

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
            <Head title={`${template.name} prompt preview`} />
            <PageHeader
                back={{ href: index(), label: 'AI templates' }}
                title={template.name}
                description={versionState(template)}
            />

            <AiTemplateTabs templateId={template.id} activeTab="preview">
                <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto">
                    <p className="text-sm text-muted-foreground">
                        The whole text the AI gets at the start of a chat. Only
                        the rules come from this template. Text in braces is
                        filled in with each property's own details.
                    </p>

                    <Field className="max-w-xs">
                        <FieldLabel htmlFor="prompt-place">Place</FieldLabel>
                        <Select
                            name="place"
                            items={items}
                            value={placeValue}
                            onValueChange={(next) =>
                                setPlaceValue(next as string)
                            }
                        >
                            <SelectTrigger id="prompt-place" className="w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectGroup>
                                    {items.map((item) => (
                                        <SelectItem
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {item.label}
                                        </SelectItem>
                                    ))}
                                </SelectGroup>
                            </SelectContent>
                        </Select>
                    </Field>

                    {template.leftOutRules.length > 0 && (
                        <Alert variant="destructive">
                            <CircleAlert />
                            <AlertTitle>
                                {template.leftOutRules.length === 1
                                    ? '1 rule is left out'
                                    : `${template.leftOutRules.length} rules are left out`}
                            </AlertTitle>
                            <AlertDescription>
                                {template.leftOutRules.join(', ')} cannot be
                                built yet. Fix them on the Flow tab.
                            </AlertDescription>
                        </Alert>
                    )}

                    {place && <AiPromptTable place={place} />}
                </div>
            </AiTemplateTabs>
        </div>
    );
}

AiTemplatePreview.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.template.name, href: show(props.template.id) },
        { title: 'Prompt preview', href: preview(props.template.id) },
    ],
    variant: 'fixed' as const,
});
