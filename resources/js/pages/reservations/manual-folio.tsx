import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowRightLeft,
    Clock,
    History,
    ListPlus,
    Plus,
    PanelRightClose,
    PanelRightOpen,
    Pencil,
    Send,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import type { ComponentProps } from 'react';
import { FolioRail } from '@/components/pms/folio/folio-rail';
import { FolioRowsTable } from '@/components/pms/folio/folio-rows-table';
import { ManualLineDialogs } from '@/components/pms/folio/manual-line-dialogs';
import { ReverseLineDialog } from '@/components/pms/folio/reverse-line-dialog';
import { ManualFolioRail } from '@/components/pms/folio/manual-folio-rail';
import {
    ManualFolioReasonDialog,
    reasonFromText,
    reasonText,
} from '@/components/pms/folio/manual-folio-reason-dialog';
import {
    isIncomplete,
    ManualFolioRows,
    newDraft,
    toPayload,
} from '@/components/pms/folio/manual-folio-rows';
import type { ManualDraft } from '@/components/pms/folio/manual-folio-rows';
import { useManualPreview } from '@/components/pms/folio/use-manual-preview';
import { FormActions } from '@/components/pms/form-actions';
import { FormError } from '@/components/pms/form-error';
import { PageHeader } from '@/components/pms/page-header';
import { Workspace } from '@/components/pms/workspace';
import { useSummaryHidden } from '@/components/pms/use-summary-hidden';
import { ThirdPartyFolioDialog } from '@/components/pms/folio/third-party-folio-dialog';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button, buttonVariants } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { folio as folioTab, index, show } from '@/routes/reservations';
import { manual as manualPage } from '@/routes/reservations/folios';
import { store } from '@/routes/reservations/folios/manual';
import { store as storeFolio } from '@/routes/reservations/folios/manual/folios';
import { move as moveCharges } from '@/routes/reservations/folio';
import { reservationOwner } from '@/components/pms/folio/folio-owner';

type Props = {
    manual: App.Data.Folio.ManualFolioPageData;
    companies?: App.Data.CityLedger.CompanyOptionData[];
};

const noop = () => undefined;

/**
 * Manual Folio Editor: lines for charges, payments and refunds that were missed, each with the day it really
 * happened, posted together with one reason. The page uses the reservation workspace: the folio rail on the left, the
 * lines of the selected folio in the centre and the summary on the right. Picking a folio in the rail reloads the page
 * for it and keeps the draft rows of every folio; Post sends them all as one batch. The browser holds only what was
 * typed; the server answers each row and the summary after every change and decides everything on post.
 * See docs/13-folio/08-manual-folio.md.
 */
export default function ManualFolio({ manual: page, companies }: Props) {
    const [reason, setReason] = useState(() =>
        reasonFromText(page.reason, page.reasonOptions),
    );
    const reasonLabel = reasonText(reason, page.reasonOptions);
    const [reasonOpen, setReasonOpen] = useState(page.reason === null);
    const [rows, setRows] = useState<ManualDraft[]>(() => [
        newDraft(page, page.folioId, 'charge', 'first'),
    ]);
    const [tab, setTab] = useState('new');
    const [addingFolio, setAddingFolio] = useState(false);
    const scheduledRows = (page.posted?.rows ?? []).filter(
        (row) => row.state === 'scheduled',
    );
    const scheduledCount = scheduledRows.filter(
        (row) => row.level === 0,
    ).length;
    const [reversing, setReversing] =
        useState<App.Data.Folio.FolioRowData | null>(null);
    const [lineTarget, setLineTarget] =
        useState<ComponentProps<typeof ManualLineDialogs>['target']>(null);
    const [closeChoices, setCloseChoices] = useState<Record<number, boolean>>(
        {},
    );
    const [summaryHidden, toggleSummary] = useSummaryHidden();
    const summaryLabel = summaryHidden ? 'Show summary' : 'Hide summary';

    const payload = useMemo(() => rows.map(toPayload), [rows]);
    const { preview, current } = useManualPreview(
        page.reservationId,
        page.folioId,
        page.preview,
        payload,
    );
    const form = useForm({});
    const errors = form.errors as Record<string, string | undefined>;
    const defaultClose =
        preview.closeBlocked === null && preview.balanceAfter === '0.00';
    const close = closeChoices[page.folioId] ?? defaultClose;
    const drafts = rows.reduce<Record<string, number>>(
        (counts, row) => ({
            ...counts,
            [row.folio_id]: (counts[row.folio_id] ?? 0) + 1,
        }),
        {},
    );
    const answers = new Map(preview.rows.map((one) => [one.key, one]));
    const unfinished = rows.some(
        (row) =>
            isIncomplete(row) ||
            (answers.get(row.key)?.refusal ?? null) !== null,
    );
    const canPost =
        rows.length > 0 &&
        reasonLabel !== '' &&
        !unfinished &&
        current &&
        !form.processing;
    const dirty = rows.some(
        (row) => !isIncomplete(row) || row.description !== '',
    );
    const guard = useUnsavedChanges(dirty && !form.processing);

    const selectFolio = (key: string) =>
        guard.visitWithout(
            manualPage.url({
                reservation: page.reservationId,
                folio: Number(key),
            }),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const change = (key: string, patch: Partial<ManualDraft>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...patch } : row,
            ),
        );

    const submit = () => {
        if (!canPost) {
            return;
        }

        form.transform(() => ({
            rows: payload,
            reason_option: reason.option,
            reason_details: reason.details,
            close: close && preview.closeBlocked === null,
            idempotency_key: page.batchKey,
        }));
        form.post(
            store.url({ reservation: page.reservationId, folio: page.folioId }),
            {
                preserveScroll: true,
                onSuccess: () => guard.proceed(),
            },
        );
    };

    const count = rows.length;

    return (
        <>
            <Head title={page.title} />

            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    submit();
                }}
                className="flex min-h-0 flex-1 flex-col"
            >
                <div
                    scroll-region=""
                    className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:overflow-hidden"
                >
                    <PageHeader
                        title="Manual Folio Editor"
                        description={
                            <span className="flex flex-wrap items-center gap-2">
                                Reason:{' '}
                                <span className="text-foreground">
                                    {reasonLabel || 'Not given yet'}
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="xs"
                                    onClick={() => setReasonOpen(true)}
                                >
                                    <Pencil data-icon="inline-start" />
                                    Edit
                                </Button>
                            </span>
                        }
                        back={{ href: page.cancelUrl, label: 'folio' }}
                    />

                    <FormError errors={errors} />

                    <Workspace
                        asideLabel="Reservation summary"
                        list={
                            <FolioRail
                                reservationId={page.reservationId}
                                items={page.rail}
                                activeKey={String(page.folioId)}
                                currency={page.currency}
                                onSelect={selectFolio}
                                drafts={drafts}
                                onAdd={() => setAddingFolio(true)}
                            />
                        }
                        hideAside={summaryHidden}
                        aside={
                            <ManualFolioRail
                                preview={preview}
                                currency={page.currency}
                                current={current}
                                close={close}
                                onCloseChange={(checked) =>
                                    setCloseChoices((all) => ({
                                        ...all,
                                        [page.folioId]: checked,
                                    }))
                                }
                            />
                        }
                    >
                        <Tabs
                            value={
                                tab === 'scheduled' && scheduledCount === 0
                                    ? 'new'
                                    : tab
                            }
                            onValueChange={setTab}
                            className="flex flex-col gap-1.5"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <TabsList variant="line">
                                    <TabsTrigger value="new">
                                        <ListPlus />
                                        New lines ({drafts[page.folioId] ?? 0})
                                    </TabsTrigger>
                                    <TabsTrigger value="posted">
                                        <History />
                                        Posted lines (
                                        {page.posted?.lineCount ?? 0})
                                    </TabsTrigger>
                                    {scheduledCount > 0 && (
                                        <TabsTrigger value="scheduled">
                                            <Clock />
                                            Scheduled ({scheduledCount})
                                        </TabsTrigger>
                                    )}
                                </TabsList>
                                <div className="flex items-center gap-2">
                                    {tab === 'new' && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                setRows((all) => [
                                                    ...all,
                                                    newDraft(
                                                        page,
                                                        page.folioId,
                                                    ),
                                                ])
                                            }
                                            disabled={
                                                rows.length >= page.maxRows
                                            }
                                        >
                                            <Plus data-icon="inline-start" />
                                            Add line
                                        </Button>
                                    )}
                                    {tab === 'posted' &&
                                        page.posted?.canMoveCharges && (
                                            <Link
                                                href={moveCharges.url(
                                                    {
                                                        reservation:
                                                            page.reservationId,
                                                    },
                                                    {
                                                        query: {
                                                            to: page.folioId,
                                                        },
                                                    },
                                                )}
                                                className={buttonVariants({
                                                    variant: 'outline',
                                                })}
                                            >
                                                <ArrowRightLeft data-icon="inline-start" />
                                                Move charges…
                                            </Link>
                                        )}
                                    <Tooltip>
                                        <TooltipTrigger
                                            render={
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="icon"
                                                    aria-label={summaryLabel}
                                                    aria-pressed={summaryHidden}
                                                    onClick={toggleSummary}
                                                />
                                            }
                                        >
                                            {summaryHidden ? (
                                                <PanelRightOpen />
                                            ) : (
                                                <PanelRightClose />
                                            )}
                                        </TooltipTrigger>
                                        <TooltipContent>
                                            {summaryLabel}
                                        </TooltipContent>
                                    </Tooltip>
                                </div>
                            </div>
                            <TabsContent value="new">
                                <ManualFolioRows
                                    page={page}
                                    folioId={page.folioId}
                                    rows={rows}
                                    onChange={change}
                                    onRemove={(key) =>
                                        setRows((all) =>
                                            all.filter(
                                                (row) => row.key !== key,
                                            ),
                                        )
                                    }
                                    preview={preview}
                                    serverErrors={errors}
                                    processing={form.processing}
                                />
                            </TabsContent>
                            <TabsContent value="posted">
                                {page.posted && (
                                    <FolioRowsTable
                                        owner={reservationOwner(
                                            page.reservationId,
                                        )}
                                        folioId={page.folioId}
                                        rows={page.posted.rows.filter(
                                            (row) => row.state !== 'scheduled',
                                        )}
                                        currency={page.currency}
                                        onAction={(row, action) => {
                                            if (action === 'reverse') {
                                                setReversing(row);
                                            } else if (row.lineId !== null) {
                                                const line =
                                                    page.lines[row.lineId];

                                                if (
                                                    line !== undefined &&
                                                    action !== 'move' &&
                                                    action !== 'refund' &&
                                                    action !== 'void' &&
                                                    action !==
                                                        'correct_price' &&
                                                    action !==
                                                        'remove_discount' &&
                                                    action !==
                                                        'remove_rounding' &&
                                                    action !==
                                                        'undo_credit_move' &&
                                                    action !== 'undo_tax_move'
                                                ) {
                                                    setLineTarget({
                                                        row,
                                                        line,
                                                        action,
                                                    });
                                                }
                                            }
                                        }}
                                        onPrintVoucher={noop}
                                    />
                                )}
                            </TabsContent>
                            <TabsContent value="scheduled">
                                {page.posted && (
                                    <FolioRowsTable
                                        owner={reservationOwner(
                                            page.reservationId,
                                        )}
                                        folioId={page.folioId}
                                        rows={scheduledRows}
                                        currency={page.currency}
                                        onAction={noop}
                                        onPrintVoucher={noop}
                                    />
                                )}
                            </TabsContent>
                        </Tabs>
                    </Workspace>
                </div>

                <FormActions fixed>
                    <Link
                        href={page.cancelUrl}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        <X data-icon="inline-start" />
                        Discard
                    </Link>
                    <Button
                        type="submit"
                        disabled={!canPost}
                        focusableWhenDisabled
                    >
                        {form.processing ? (
                            <Spinner data-icon="inline-start" />
                        ) : (
                            <Send data-icon="inline-start" />
                        )}
                        {count === 1 ? 'Post 1 line' : `Post ${count} lines`}
                    </Button>
                </FormActions>
            </form>

            <ManualFolioReasonDialog
                open={reasonOpen}
                onOpenChange={setReasonOpen}
                options={page.reasonOptions}
                initial={reason}
                onConfirm={setReason}
                reservationId={page.reservationId}
                folioId={page.folioId}
            />

            <ManualLineDialogs
                context={page}
                reason={reasonLabel}
                target={lineTarget}
                onClose={() => setLineTarget(null)}
            />

            <ReverseLineDialog
                owner={reservationOwner(page.reservationId)}
                folioId={page.folioId}
                row={reversing}
                onClose={() => setReversing(null)}
            />

            <ThirdPartyFolioDialog
                open={addingFolio}
                onOpenChange={setAddingFolio}
                reservationId={page.reservationId}
                canViewCompany={page.canViewCompany}
                companies={companies}
                url={storeFolio.url({
                    reservation: page.reservationId,
                    folio: page.folioId,
                })}
                preserveState
            />

            <UnsavedChangesDialog
                guard={guard}
                name="these manual lines"
                saving={form.processing}
                onSave={submit}
            />
        </>
    );
}

ManualFolio.layout = (props: {
    manual: App.Data.Folio.ManualFolioPageData;
    property: App.Data.Property.PropertySummaryData;
}) => ({
    variant: 'fixed' as const,
    breadcrumbs: [
        { title: 'Reservations', href: index(props.property.code) },
        {
            title: props.manual.reference,
            href: show({
                property: props.property.code,
                reservation: props.manual.reservationId,
            }),
        },
        {
            title: 'Folio',
            href: folioTab({
                property: props.property.code,
                reservation: props.manual.reservationId,
            }),
        },
        {
            title: 'Manual Folio Editor',
            href: manualPage({
                property: props.property.code,
                reservation: props.manual.reservationId,
                folio: props.manual.folioId,
            }),
        },
    ],
});
