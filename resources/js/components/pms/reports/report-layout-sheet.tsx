import {
    closestCenter,
    DndContext,
    KeyboardSensor,
    PointerSensor,
    useSensor,
    useSensors,
} from '@dnd-kit/core';
import type { DragEndEvent } from '@dnd-kit/core';
import {
    SortableContext,
    sortableKeyboardCoordinates,
    useSortable,
    verticalListSortingStrategy,
} from '@dnd-kit/sortable';
import { router, usePage } from '@inertiajs/react';
import {
    AlignCenter,
    AlignLeft,
    AlignRight,
    ArrowDown,
    ArrowUp,
    ExternalLink,
    GripVertical,
    RotateCcw,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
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
import {
    Field,
    FieldContent,
    FieldGroup,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { destroy, preview, update } from '@/routes/reports/layout';

type Layout = App.Data.Reports.ReportLayoutData;
type Align = App.Data.Reports.ReportLayoutColumnData['align'];

const ALIGNMENTS: { value: Align; label: string; Icon: typeof AlignLeft }[] = [
    { value: 'left', label: 'Left', Icon: AlignLeft },
    { value: 'center', label: 'Center', Icon: AlignCenter },
    { value: 'right', label: 'Right', Icon: AlignRight },
];

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The report slug, for example `arrivals`. */
    report: string;
    /** The report name, for the title. */
    reportLabel: string;
    /** The saved layout. */
    saved: Layout;
    /** The draft the page shows in its table. The sheet edits it. */
    draft: Layout;
    onDraftChange: (draft: Layout) => void;
    orientations: EnumOption[];
    /** The fields the preview sends: `from` and `to`, or `date` for a report of one date, and any filters of the page. */
    dates: Record<string, string>;
    /** Called after Save or Reset worked, to close the sheet without the discard question. */
    onDone: () => void;
    /** Replaces the default line under the title, for a board whose table does not follow the draft. */
    description?: string;
    /** Extra buttons next to Reset and Preview, for example Match screen on the Housekeeping board. */
    footerActions?: ReactNode;
    /** False for a screen-only layout (the guest list): no Orientation and no Preview PDF. */
    printable?: boolean;
    /** Columns that always show: their switch stays on and cannot be turned off. They can still move. */
    lockedKeys?: string[];
    /** The URLs to save, reset and preview, for a layout kept outside the report layouts (a saved reservations view). */
    urls?: { update: string; reset: string; preview: string };
    /** Replaces the text of the reset question. */
    resetDescription?: string;
};

const PREVIEW_FORM_ID = 'report-layout-preview';

function sameLayout(a: Layout, b: Layout): boolean {
    return (
        a.orientation === b.orientation &&
        a.columns.length === b.columns.length &&
        a.columns.every(
            (column, index) =>
                column.key === b.columns[index].key &&
                column.visible === b.columns[index].visible &&
                column.align === b.columns[index].align,
        )
    );
}

/** One column row. Only the grip handle starts a drag, so the switch and the alignment stay clickable. */
function SortableColumnRow({
    id,
    label,
    children,
}: {
    id: string;
    label: string;
    children: ReactNode;
}) {
    const {
        attributes,
        listeners,
        setNodeRef,
        setActivatorNodeRef,
        transform,
        transition,
        isDragging,
    } = useSortable({ id });

    return (
        <li
            ref={setNodeRef}
            style={{
                transform: transform
                    ? `translate3d(${Math.round(transform.x)}px, ${Math.round(transform.y)}px, 0) scaleX(${transform.scaleX}) scaleY(${transform.scaleY})`
                    : undefined,
                transition,
            }}
            className={`flex items-center gap-3 bg-popover px-3 py-2 ${
                isDragging ? 'relative z-10 shadow-md' : ''
            }`}
        >
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                className="cursor-grab touch-none"
                aria-label={`Drag to reorder ${label}`}
                ref={setActivatorNodeRef}
                {...attributes}
                {...listeners}
            >
                <GripVertical />
            </Button>
            {children}
        </li>
    );
}

/**
 * The column layout of a report: orientation, the order and visibility of every column, a PDF preview and reset. The
 * page owns the draft, so its table follows each change. See docs/22-reports/01-core-reports.md.
 */
export function ReportLayoutSheet({
    open,
    onOpenChange,
    report,
    reportLabel,
    saved,
    draft,
    onDraftChange,
    orientations,
    dates,
    onDone,
    description,
    footerActions,
    printable = true,
    lockedKeys = [],
    urls = {
        update: update.url({ report }),
        reset: destroy.url({ report }),
        preview: preview.url({ report }),
    },
    resetDescription = 'The saved orientation, column order and alignment are deleted for everyone. The report goes back to its default layout.',
}: Props) {
    const { csrfToken } = usePage().props;
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<Partial<Record<string, string>>>({});
    const [confirmingReset, setConfirmingReset] = useState(false);
    const [resetting, setResetting] = useState(false);

    const visibleCount = draft.columns.filter(
        (column) => column.visible,
    ).length;
    const dirty = !sameLayout(draft, saved);

    const move = (index: number, to: number) => {
        const columns = [...draft.columns];
        const [moved] = columns.splice(index, 1);

        columns.splice(to, 0, moved);
        onDraftChange({ ...draft, columns });
    };

    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, {
            coordinateGetter: sortableKeyboardCoordinates,
        }),
    );

    const handleDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) {
            return;
        }

        const from = draft.columns.findIndex((c) => c.key === active.id);
        const to = draft.columns.findIndex((c) => c.key === over.id);

        if (from !== -1 && to !== -1) {
            move(from, to);
        }
    };

    const toggle = (index: number, visible: boolean) => {
        onDraftChange({
            ...draft,
            columns: draft.columns.map((column, position) =>
                position === index ? { ...column, visible } : column,
            ),
        });
    };

    const align = (index: number, next: Align) => {
        onDraftChange({
            ...draft,
            columns: draft.columns.map((column, position) =>
                position === index ? { ...column, align: next } : column,
            ),
        });
    };

    const save = () => {
        router.put(
            urls.update,
            {
                orientation: draft.orientation,
                columns: draft.columns.map((column) => ({
                    key: column.key,
                    visible: column.visible,
                    align: column.align,
                })),
            },
            {
                preserveScroll: true,
                onStart: () => {
                    setProcessing(true);
                    setErrors({});
                },
                onError: (next) => setErrors(next),
                onSuccess: onDone,
                onFinish: () => setProcessing(false),
            },
        );
    };

    const reset = () => {
        router.delete(urls.reset, {
            preserveScroll: true,
            onStart: () => setResetting(true),
            onSuccess: () => {
                setConfirmingReset(false);
                onDone();
            },
            onFinish: () => setResetting(false),
        });
    };

    return (
        <>
            <FormOverlay
                variant="sheet"
                open={open}
                onOpenChange={onOpenChange}
                title={`Layout · ${reportLabel}`}
                description={
                    description ??
                    (printable
                        ? 'Choose the paper orientation and the columns, in the order they show, and how each aligns. The table behind this panel shows your changes.'
                        : 'Choose the columns, in the order they show, and how each aligns. The table behind this panel shows your changes.')
                }
                errors={errors}
                dirty={dirty}
                discardTitle="Discard layout changes?"
                onSubmit={save}
                submitLabel="Save"
                processing={processing}
                footer={
                    <div className="flex w-full flex-wrap items-center justify-between gap-2">
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setConfirmingReset(true)}
                            >
                                <RotateCcw data-icon="inline-start" />
                                Reset to default
                            </Button>
                            {printable && (
                                <Button
                                    type="submit"
                                    form={PREVIEW_FORM_ID}
                                    variant="outline"
                                >
                                    Preview PDF
                                    <ExternalLink data-icon="inline-end" />
                                </Button>
                            )}
                            {footerActions}
                        </div>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => onOpenChange(false)}
                            >
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Save
                            </Button>
                        </div>
                    </div>
                }
            >
                <FieldGroup>
                    {printable && (
                        <FieldSet>
                            <FieldLegend variant="label">
                                Orientation
                            </FieldLegend>
                            <RadioGroup
                                value={draft.orientation}
                                onValueChange={(orientation) =>
                                    onDraftChange({
                                        ...draft,
                                        orientation:
                                            orientation as Layout['orientation'],
                                    })
                                }
                                className="flex flex-wrap gap-4"
                            >
                                {orientations.map((option) => (
                                    <Field
                                        key={option.value}
                                        orientation="horizontal"
                                        className="w-auto"
                                    >
                                        <RadioGroupItem
                                            id={`orientation-${option.value}`}
                                            value={option.value}
                                        />
                                        <FieldLabel
                                            htmlFor={`orientation-${option.value}`}
                                        >
                                            {option.label}
                                        </FieldLabel>
                                    </Field>
                                ))}
                            </RadioGroup>
                        </FieldSet>
                    )}

                    <FieldSet>
                        <FieldLegend variant="label">Columns</FieldLegend>
                        <DndContext
                            sensors={sensors}
                            collisionDetection={closestCenter}
                            onDragEnd={handleDragEnd}
                        >
                            <SortableContext
                                items={draft.columns.map((c) => c.key)}
                                strategy={verticalListSortingStrategy}
                            >
                                <ul className="flex flex-col divide-y rounded-md border">
                                    {draft.columns.map((column, index) => (
                                        <SortableColumnRow
                                            key={column.key}
                                            id={column.key}
                                            label={column.label}
                                        >
                                            <Switch
                                                size="sm"
                                                id={`column-${column.key}`}
                                                checked={
                                                    column.visible ||
                                                    lockedKeys.includes(
                                                        column.key,
                                                    )
                                                }
                                                disabled={
                                                    lockedKeys.includes(
                                                        column.key,
                                                    ) ||
                                                    (column.visible &&
                                                        visibleCount === 1)
                                                }
                                                onCheckedChange={(checked) =>
                                                    toggle(index, checked)
                                                }
                                            />
                                            <FieldContent className="min-w-0 flex-1">
                                                <FieldLabel
                                                    htmlFor={`column-${column.key}`}
                                                    className="truncate"
                                                >
                                                    {column.label}
                                                </FieldLabel>
                                            </FieldContent>
                                            <ToggleGroup
                                                variant="outline"
                                                size="sm"
                                                spacing={0}
                                                aria-label={`Align ${column.label}`}
                                                value={[column.align]}
                                                onValueChange={(values) => {
                                                    const next =
                                                        ALIGNMENTS.find(
                                                            (option) =>
                                                                option.value ===
                                                                values[0],
                                                        );

                                                    if (next) {
                                                        align(
                                                            index,
                                                            next.value,
                                                        );
                                                    }
                                                }}
                                            >
                                                {ALIGNMENTS.map(
                                                    ({
                                                        value,
                                                        label,
                                                        Icon,
                                                    }) => (
                                                        <ToggleGroupItem
                                                            key={value}
                                                            value={value}
                                                            aria-label={`${label} align ${column.label}`}
                                                        >
                                                            <Icon />
                                                        </ToggleGroupItem>
                                                    ),
                                                )}
                                            </ToggleGroup>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label={`Move ${column.label} up`}
                                                disabled={index === 0}
                                                onClick={() =>
                                                    move(index, index - 1)
                                                }
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon-sm"
                                                aria-label={`Move ${column.label} down`}
                                                disabled={
                                                    index ===
                                                    draft.columns.length - 1
                                                }
                                                onClick={() =>
                                                    move(index, index + 1)
                                                }
                                            >
                                                <ArrowDown />
                                            </Button>
                                        </SortableColumnRow>
                                    ))}
                                </ul>
                            </SortableContext>
                        </DndContext>
                    </FieldSet>
                </FieldGroup>
            </FormOverlay>

            {printable && (
                <form
                    id={PREVIEW_FORM_ID}
                    method="post"
                    action={urls.preview}
                    target="_blank"
                    hidden
                >
                    <input type="hidden" name="_token" value={csrfToken} />
                    {Object.entries(dates).map(([name, value]) => (
                        <input
                            key={name}
                            type="hidden"
                            name={name}
                            value={value}
                        />
                    ))}
                    <input
                        type="hidden"
                        name="orientation"
                        value={draft.orientation}
                    />
                    {draft.columns.map((column, index) => (
                        <span key={column.key}>
                            <input
                                type="hidden"
                                name={`columns[${index}][key]`}
                                value={column.key}
                            />
                            <input
                                type="hidden"
                                name={`columns[${index}][visible]`}
                                value={column.visible ? '1' : '0'}
                            />
                            <input
                                type="hidden"
                                name={`columns[${index}][align]`}
                                value={column.align}
                            />
                        </span>
                    ))}
                </form>
            )}

            <AlertDialog
                open={confirmingReset}
                onOpenChange={setConfirmingReset}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Reset the {reportLabel} layout?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {resetDescription}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={resetting}
                            focusableWhenDisabled
                            onClick={reset}
                        >
                            {resetting && <Spinner data-icon="inline-start" />}
                            Reset layout
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
