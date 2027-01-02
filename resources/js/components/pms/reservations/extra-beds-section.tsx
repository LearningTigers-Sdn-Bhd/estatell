import { Form } from '@inertiajs/react';
import { BedSingle, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/pms/date-text';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { ExtraBedSheet } from '@/components/pms/reservations/extra-bed-sheet';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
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
import { destroy } from '@/routes/reservations/units/extra-beds';

type Bed = App.Data.ExtraBeds.UnitExtraBedData;

function RemoveExtraBedDialog({
    reservationId,
    bed,
}: {
    reservationId: number;
    bed: Bed;
}) {
    const [open, setOpen] = useState(false);

    return (
        <AlertDialog open={open} onOpenChange={setOpen}>
            <AlertDialogTrigger
                render={
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        aria-label={`Remove ${bed.name}`}
                    />
                }
            >
                <Trash2 />
            </AlertDialogTrigger>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Remove {bed.name}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        It is taken out of {bed.unitLabel}. Nights not charged
                        yet will not be charged. Nights already charged stay on
                        the folio.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...destroy.form({
                        reservation: reservationId,
                        unit: bed.unitId,
                        extraBed: bed.id,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={processing}
                                focusableWhenDisabled
                            >
                                {processing && (
                                    <Spinner data-icon="inline-start" />
                                )}
                                Remove extra bed
                            </Button>
                        </AlertDialogFooter>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

/**
 * The extra beds in the rooms of a reservation, above its add-ons. The nightly charges of a bed are add-on rows below.
 */
export function ExtraBedsSection({
    reservationId,
    extraBeds,
    canManage,
    currency,
}: {
    reservationId: number;
    extraBeds: App.Data.ExtraBeds.ReservationExtraBedsData;
    canManage: boolean;
    currency: App.Data.Property.CurrencyData | null;
}) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<Bed | null>(null);
    const { beds, options, units } = extraBeds;
    const canAdd = canManage && units.length > 0 && options.length > 0;
    const show = (bed: Bed | null) => {
        setEditing(bed);
        setOpen(true);
    };

    return (
        <section className="flex flex-col gap-4">
            <div className="flex items-center justify-between gap-3 ps-3 pt-2">
                <h2 className="font-heading text-base font-medium">
                    Extra beds
                </h2>
                {canAdd && (
                    <Button variant="outline" onClick={() => show(null)}>
                        <Plus data-icon="inline-start" />
                        Add extra bed
                    </Button>
                )}
            </div>
            <div className="overflow-hidden rounded-xl border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Type</TableHead>
                            <TableHead>Room</TableHead>
                            <TableHead>Guest</TableHead>
                            <TableHead>First night</TableHead>
                            <TableHead>Take out on</TableHead>
                            <TableHead className="text-right">Nights</TableHead>
                            <TableHead className="text-right">
                                Per night
                            </TableHead>
                            {canManage && (
                                <TableHead className="w-20">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            )}
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {beds.length === 0 && (
                            <TableRow className="hover:bg-transparent">
                                <TableCell colSpan={canManage ? 8 : 7}>
                                    <EmptyState
                                        icon={BedSingle}
                                        title="No extra beds"
                                        description={
                                            options.length === 0 &&
                                            units.length > 0
                                                ? 'Add the types you own in Products › Extra beds first.'
                                                : 'Extra beds and mattresses in these rooms appear here.'
                                        }
                                    />
                                </TableCell>
                            </TableRow>
                        )}
                        {beds.map((bed) => (
                            <TableRow key={bed.id}>
                                <TableCell className="font-medium">
                                    {bed.name}
                                </TableCell>
                                <TableCell>{bed.unitLabel}</TableCell>
                                <TableCell>
                                    {bed.guest ?? (
                                        <span className="text-muted-foreground">
                                            Not set
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    <DateText date={bed.startsOn} />
                                </TableCell>
                                <TableCell>
                                    <DateText date={bed.endsOn} />
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {bed.nights}
                                </TableCell>
                                <TableCell className="text-right">
                                    {Number(bed.unitAmount) === 0 ? (
                                        'Free'
                                    ) : (
                                        <MoneyText
                                            amount={bed.unitAmount}
                                            currency={currency}
                                        />
                                    )}
                                </TableCell>
                                {canManage && (
                                    <TableCell>
                                        {bed.canChange && (
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Change ${bed.name}`}
                                                    onClick={() => show(bed)}
                                                >
                                                    <Pencil />
                                                </Button>
                                                <RemoveExtraBedDialog
                                                    reservationId={
                                                        reservationId
                                                    }
                                                    bed={bed}
                                                />
                                            </div>
                                        )}
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            <ExtraBedSheet
                open={open}
                onOpenChange={setOpen}
                reservationId={reservationId}
                extraBeds={extraBeds}
                bed={editing}
                currency={currency}
            />
        </section>
    );
}
