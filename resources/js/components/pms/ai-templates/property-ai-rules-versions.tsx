import { Form } from '@inertiajs/react';
import { History } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { restore } from '@/routes/admin/properties/ai-rules/versions';

type Version = App.Data.AiAssistant.AiTemplateVersionRowData;

/**
 * A property's published AI rules versions in a Sheet, each with Restore, which copies it into the draft after a
 * confirm. Disabled while the canvas has unsaved changes, as a restore replaces the draft.
 */
export function PropertyAiRulesVersions({
    code,
    propertyName,
    versions,
    hasDraft,
    disabled = false,
}: {
    code: string;
    propertyName: string;
    versions: Version[];
    hasDraft: boolean;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [toRestore, setToRestore] = useState<Version | null>(null);

    return (
        <>
            <Button
                variant="outline"
                disabled={disabled}
                onClick={() => setOpen(true)}
            >
                <History data-icon="inline-start" />
                Versions
            </Button>

            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent className="w-full overflow-y-auto data-[side=right]:sm:max-w-lg">
                    <SheetHeader>
                        <SheetTitle>{propertyName} versions</SheetTitle>
                        <SheetDescription>
                            Restore copies a version into the draft. Guests keep
                            the live rules until you publish the draft.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="px-4 pb-4">
                        {versions.length === 0 ? (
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
                                        {versions.map((version) => (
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
                                                        date={
                                                            version.publishedAt
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setToRestore(
                                                                version,
                                                            )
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
                </SheetContent>
            </Sheet>

            <AlertDialog
                open={toRestore !== null}
                onOpenChange={(isOpen) => !isOpen && setToRestore(null)}
            >
                {toRestore && (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Copy v{toRestore.number} into the draft?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {hasDraft ? 'This replaces your draft. ' : ''}
                                Guests keep the live rules until you publish.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <Form
                            {...restore.form({
                                property: code,
                                version: toRestore.id,
                            })}
                            disableWhileProcessing
                            onSuccess={() => {
                                setToRestore(null);
                                setOpen(false);
                            }}
                        >
                            {({ processing }) => (
                                <AlertDialogFooter>
                                    <AlertDialogCancel disabled={processing}>
                                        Cancel
                                    </AlertDialogCancel>
                                    <Button
                                        type="submit"
                                        variant={
                                            hasDraft ? 'destructive' : 'default'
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
        </>
    );
}
