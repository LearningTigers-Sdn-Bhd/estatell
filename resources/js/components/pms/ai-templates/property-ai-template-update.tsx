import { router } from '@inertiajs/react';
import { GitCompare } from 'lucide-react';
import { useState } from 'react';
import { StatusBadge } from '@/components/pms/status-badge';
import {
    Alert,
    AlertAction,
    AlertDescription,
    AlertTitle,
} from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { update as applyUpdate } from '@/routes/admin/properties/ai-rules';

type Update = App.Data.AiAssistant.AiTemplateUpdateData;
type Row = App.Data.AiAssistant.AiTemplateUpdateRowData;

/** One line the AI reads, or a dash when there is none. */
function LineBox({ title, line }: { title: string; line: string | null }) {
    return (
        <div className="flex min-w-0 flex-1 flex-col gap-1 rounded-md bg-muted p-2 text-xs">
            <span className="font-medium">{title}</span>
            <p className="break-words whitespace-pre-wrap text-muted-foreground">
                {line ?? '—'}
            </p>
        </div>
    );
}

function UpdateRow({
    row,
    toNumber,
    ticked,
    onTick,
}: {
    row: Row;
    toNumber: number;
    ticked: boolean;
    onTick: (ticked: boolean) => void;
}) {
    const id = `update-${row.key}`;

    return (
        <li className="flex flex-col gap-2 rounded-lg border p-3">
            <div className="flex items-start gap-2">
                {row.isChoice && (
                    <Checkbox
                        id={id}
                        checked={ticked}
                        onCheckedChange={(checked) => onTick(checked === true)}
                        className="mt-0.5"
                    />
                )}
                <label
                    htmlFor={row.isChoice ? id : undefined}
                    className="flex min-w-0 flex-1 flex-col gap-1"
                >
                    <span className="flex flex-wrap items-center gap-2 text-sm font-medium">
                        <span className="break-words">{row.label}</span>
                        <StatusBadge status={row.kind} />
                    </span>
                    <span className="text-xs text-muted-foreground">
                        {row.description}
                    </span>
                </label>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
                <LineBox
                    title={`Template v${toNumber}`}
                    line={row.templateLine}
                />
                <LineBox title="This property" line={row.propertyLine} />
            </div>
        </li>
    );
}

/**
 * The template update notice on a property's AI rules tab, and its Compare sheet: one row per rule that differs, ticked
 * as docs/35-ai-assistant/07-ai-templates.md#template-to-property says. Apply puts the ticked rules into the draft.
 */
export function PropertyAiTemplateUpdate({
    code,
    propertyName,
    update,
    draftUpdatedAt,
    disabled = false,
}: {
    code: string;
    propertyName: string;
    update: Update;
    draftUpdatedAt: string | null;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [ticked, setTicked] = useState<string[]>([]);
    const [applying, setApplying] = useState(false);

    function openCompare() {
        setTicked(
            update.rows
                .filter((row) => row.isChoice && row.ticked)
                .map((row) => row.key),
        );
        setOpen(true);
    }

    function apply() {
        router.put(
            applyUpdate.url(code),
            { draft_updated_at: draftUpdatedAt, keys: ticked },
            {
                preserveScroll: true,
                onStart: () => setApplying(true),
                onFinish: () => setApplying(false),
                onSuccess: () => setOpen(false),
            },
        );
    }

    return (
        <>
            <Alert>
                <GitCompare />
                <AlertTitle>
                    {update.templateName} v{update.toNumber} is out.
                </AlertTitle>
                <AlertDescription>
                    {propertyName} uses v{update.fromNumber}. Its locked rules
                    are already up to date.
                </AlertDescription>
                <AlertAction>
                    <Button
                        variant="outline"
                        size="sm"
                        disabled={disabled}
                        onClick={openCompare}
                    >
                        Compare
                    </Button>
                </AlertAction>
            </Alert>

            <Sheet
                open={open}
                onOpenChange={(isOpen) => !applying && setOpen(isOpen)}
            >
                <SheetContent className="w-full data-[side=right]:sm:max-w-[640px]">
                    <SheetHeader>
                        <SheetTitle>
                            {update.templateName} v{update.fromNumber} to v
                            {update.toNumber}
                        </SheetTitle>
                        <SheetDescription>
                            Tick the changes to take. Apply puts them in the
                            draft; guests keep the live rules until you publish.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="min-h-0 flex-1 overflow-y-auto px-4">
                        {update.rows.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No editable rule changed. Apply moves{' '}
                                {propertyName} to v{update.toNumber}.
                            </p>
                        ) : (
                            <ul className="flex flex-col gap-2">
                                {update.rows.map((row) => (
                                    <UpdateRow
                                        key={row.key}
                                        row={row}
                                        toNumber={update.toNumber}
                                        ticked={ticked.includes(row.key)}
                                        onTick={(isTicked) =>
                                            setTicked((keys) =>
                                                isTicked
                                                    ? [...keys, row.key]
                                                    : keys.filter(
                                                          (key) =>
                                                              key !== row.key,
                                                      ),
                                            )
                                        }
                                    />
                                ))}
                            </ul>
                        )}
                    </div>

                    <SheetFooter className="flex-row justify-end border-t">
                        <Button
                            variant="outline"
                            disabled={applying}
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            onClick={apply}
                            disabled={applying}
                            focusableWhenDisabled
                        >
                            {applying && <Spinner data-icon="inline-start" />}
                            Apply
                        </Button>
                    </SheetFooter>
                </SheetContent>
            </Sheet>
        </>
    );
}
