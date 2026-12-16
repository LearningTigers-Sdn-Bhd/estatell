import { Head } from '@inertiajs/react';
import {
    Check,
    CircleAlert,
    Copy,
    ScrollText,
    TableProperties,
} from 'lucide-react';
import { useState } from 'react';
import { AiPromptTable } from '@/components/pms/ai-templates/ai-prompt-table';
import { AiPromptText } from '@/components/pms/ai-templates/ai-prompt-text';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { PageHeader } from '@/components/pms/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { useClipboard } from '@/hooks/use-clipboard';
import { dashboard } from '@/routes/admin';
import { index, preview, show } from '@/routes/admin/ai-templates';

type Template = App.Data.AiAssistant.AiTemplatePreviewData;
type View = 'table' | 'exact';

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

/** The whole prompt as one text, joined as a guest's chat joins it, with Copy. */
function ExactText({ text }: { text: string }) {
    const [copiedText, copy] = useClipboard();
    const isCopied = copiedText === text;

    return (
        <section className="flex shrink-0 flex-col gap-3 rounded-lg border p-4">
            <Button
                variant="outline"
                size="sm"
                className="self-end"
                onClick={() => copy(text)}
            >
                {isCopied ? (
                    <Check data-icon="inline-start" />
                ) : (
                    <Copy data-icon="inline-start" />
                )}
                {isCopied ? 'Copied' : 'Copy'}
            </Button>
            <AiPromptText text={text} className="font-mono" />
        </section>
    );
}

export default function AiTemplatePreview({
    template,
}: {
    template: Template;
}) {
    const [placeValue, setPlaceValue] = useState(
        template.places[0]?.value ?? '',
    );
    const [view, setView] = useState<View>('table');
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

                    <div className="flex flex-wrap items-end justify-between gap-3">
                        <Field className="max-w-xs">
                            <FieldLabel htmlFor="prompt-place">
                                Place
                            </FieldLabel>
                            <Select
                                name="place"
                                items={items}
                                value={placeValue}
                                onValueChange={(next) =>
                                    setPlaceValue(next as string)
                                }
                            >
                                <SelectTrigger
                                    id="prompt-place"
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
                        <ToggleGroup
                            variant="outline"
                            spacing={0}
                            aria-label="View"
                            value={[view]}
                            onValueChange={(values) => {
                                const next = values[0];

                                if (next === 'table' || next === 'exact') {
                                    setView(next);
                                }
                            }}
                        >
                            <ToggleGroupItem value="table">
                                <TableProperties />
                                Table
                            </ToggleGroupItem>
                            <ToggleGroupItem value="exact">
                                <ScrollText />
                                Exact text
                            </ToggleGroupItem>
                        </ToggleGroup>
                    </div>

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

                    {place &&
                        (view === 'table' ? (
                            <AiPromptTable place={place} />
                        ) : (
                            <ExactText
                                text={place.parts
                                    .map((part) => part.text)
                                    .join('\n\n')}
                            />
                        ))}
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
