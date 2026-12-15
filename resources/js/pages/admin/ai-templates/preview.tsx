import { Head } from '@inertiajs/react';
import { CircleAlert, Info } from 'lucide-react';
import { useState } from 'react';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { PageHeader } from '@/components/pms/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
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
type Part = App.Data.AiAssistant.AiPromptPartData;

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

/** The text word for word, with each {placeholder} for a property's own value greyed out. */
function PartText({ text }: { text: string }) {
    return (
        <pre className="font-mono text-sm break-words whitespace-pre-wrap">
            {text.split(/(\{[^}]+\})/).map((piece, i) =>
                /^\{[^}]+\}$/.test(piece) ? (
                    <span
                        key={i}
                        className="rounded-sm bg-muted px-1 text-muted-foreground"
                    >
                        {piece}
                    </span>
                ) : (
                    piece
                ),
            )}
        </pre>
    );
}

function PromptPart({ part }: { part: Part }) {
    return (
        <section className="flex flex-col gap-2 rounded-lg border p-4">
            <div>
                {part.fromCode ? (
                    <Badge variant="outline">From code</Badge>
                ) : (
                    <Badge>From this template</Badge>
                )}
            </div>
            <PartText text={part.text} />
        </section>
    );
}

export default function AiTemplatePreview({
    template,
}: {
    template: Template;
}) {
    const [channelValue, setChannelValue] = useState(
        template.channels[0]?.value ?? '',
    );
    const channel =
        template.channels.find((item) => item.value === channelValue) ??
        template.channels[0];
    const items = template.channels.map((item) => ({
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
                        <FieldLabel htmlFor="prompt-channel">
                            Chat channel
                        </FieldLabel>
                        <Select
                            name="channel"
                            items={items}
                            value={channelValue}
                            onValueChange={(next) =>
                                setChannelValue(next as string)
                            }
                        >
                            <SelectTrigger
                                id="prompt-channel"
                                className="w-full"
                            >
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

                    {channel && channel.missingToolRules.length > 0 && (
                        <Alert>
                            <Info />
                            <AlertTitle>
                                {channel.missingToolRules.length === 1
                                    ? '1 rule is left out on this channel'
                                    : `${channel.missingToolRules.length} rules are left out on this channel`}
                            </AlertTitle>
                            <AlertDescription>
                                <ul className="list-disc pl-4">
                                    {channel.missingToolRules.map((note) => (
                                        <li key={note}>{note}</li>
                                    ))}
                                </ul>
                                Guests here never get these rules.
                            </AlertDescription>
                        </Alert>
                    )}

                    {channel && (
                        <div className="flex flex-col gap-3">
                            {channel.parts.map((part, i) => (
                                <PromptPart key={i} part={part} />
                            ))}
                        </div>
                    )}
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
