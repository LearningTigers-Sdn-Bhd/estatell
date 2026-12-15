import { Form, Head } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useState } from 'react';
import { AiTemplateTabs } from '@/components/pms/ai-templates/ai-template-tabs';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { PageHeader } from '@/components/pms/page-header';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { dashboard } from '@/routes/admin';
import { index, show, versions } from '@/routes/admin/ai-templates';
import { restore } from '@/routes/admin/ai-templates/versions';

type Template = App.Data.AiAssistant.AiTemplateVersionsData;
type Version = App.Data.AiAssistant.AiTemplateVersionRowData;

export default function AiTemplateVersions({
    template,
}: {
    template: Template;
}) {
    const [toRestore, setToRestore] = useState<Version | null>(null);

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-4 p-4">
            <Head title={`${template.name} versions`} />
            <PageHeader
                back={{ href: index(), label: 'AI templates' }}
                title={template.name}
                description={
                    template.liveNumber === null
                        ? 'Not published yet.'
                        : `v${template.liveNumber} is live.`
                }
            />

            <AiTemplateTabs templateId={template.id} activeTab="versions">
                <div className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto">
                    <p className="text-sm text-muted-foreground">
                        Restore copies a version into the draft. Guests keep the
                        live rules until you publish the draft.
                    </p>

                    {template.versions.length === 0 ? (
                        <EmptyState
                            icon={History}
                            title="No versions yet"
                            description="Each publish adds a version here."
                        />
                    ) : (
                        <div className="overflow-hidden rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Version</TableHead>
                                        <TableHead>Published by</TableHead>
                                        <TableHead>Published</TableHead>
                                        <TableHead>
                                            <span className="sr-only">
                                                Actions
                                            </span>
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {template.versions.map((version) => (
                                        <TableRow key={version.id}>
                                            <TableCell>
                                                <div className="flex items-center gap-2">
                                                    v{version.number}
                                                    {version.isLive && (
                                                        <Badge>Live</Badge>
                                                    )}
                                                </div>
                                            </TableCell>
                                            <TableCell>
                                                {version.publishedBy ?? (
                                                    <span className="text-muted-foreground">
                                                        —
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell>
                                                <DateText
                                                    date={version.publishedAt}
                                                />
                                            </TableCell>
                                            <TableCell className="text-right">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setToRestore(version)
                                                    }
                                                >
                                                    Restore
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    )}
                </div>
            </AiTemplateTabs>

            <AlertDialog
                open={toRestore !== null}
                onOpenChange={(open) => !open && setToRestore(null)}
            >
                {toRestore && (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Copy v{toRestore.number} into the draft?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {template.hasDraft
                                    ? 'This replaces your draft. '
                                    : ''}
                                Guests keep the live rules until you publish.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <Form
                            {...restore.form({
                                aiTemplate: template.id,
                                version: toRestore.id,
                            })}
                            disableWhileProcessing
                        >
                            {({ processing }) => (
                                <AlertDialogFooter>
                                    <AlertDialogCancel disabled={processing}>
                                        Cancel
                                    </AlertDialogCancel>
                                    <Button
                                        type="submit"
                                        variant={
                                            template.hasDraft
                                                ? 'destructive'
                                                : 'default'
                                        }
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        Restore
                                    </Button>
                                </AlertDialogFooter>
                            )}
                        </Form>
                    </AlertDialogContent>
                )}
            </AlertDialog>
        </div>
    );
}

AiTemplateVersions.layout = (props: { template: Template }) => ({
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'AI templates', href: index() },
        { title: props.template.name, href: show(props.template.id) },
        { title: 'Versions', href: versions(props.template.id) },
    ],
    variant: 'fixed' as const,
});
