import { Head, router } from '@inertiajs/react';
import { BedSingle, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import { MoneyText } from '@/components/pms/money-text';
import { PageHeader } from '@/components/pms/page-header';
import {
    ExtraBedDialog,
    extraBedValues,
} from '@/components/pms/settings/extra-bed-dialog';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { toast } from '@/components/ui/toast';
import { index, update } from '@/routes/settings/extra-beds';

type ExtraBed = App.Data.ExtraBeds.ExtraBedData;

/**
 * Products › Extra beds: the types of extra beds and mattresses, how many the property owns, and the price per night.
 */
export default function ExtraBedsIndex({
    extraBeds,
    taxes,
    currency,
}: {
    extraBeds: ExtraBed[];
    taxes: App.Data.Catalogues.ChargeItemTaxData[];
    currency: App.Data.Property.CurrencyData;
}) {
    const [open, setOpen] = useState(false);
    const [editing, setEditing] = useState<ExtraBed | null>(null);
    const [busyId, setBusyId] = useState<number | null>(null);
    const show = (extraBed: ExtraBed | null) => {
        setEditing(extraBed);
        setOpen(true);
    };

    const toggleActive = (extraBed: ExtraBed, active: boolean) => {
        router
            .optimistic<{ extraBeds: ExtraBed[] }>((props) => ({
                extraBeds: props.extraBeds.map((item) =>
                    item.id === extraBed.id ? { ...item, active } : item,
                ),
            }))
            .put(
                update.url({ extraBed: extraBed.id }),
                { ...extraBedValues(extraBed), active },
                {
                    preserveScroll: true,
                    onStart: () => setBusyId(extraBed.id),
                    onFinish: () => setBusyId(null),
                    onError: (errors) =>
                        toast.add({
                            title:
                                Object.values(errors)[0] ??
                                'The change could not be saved.',
                            type: 'error',
                        }),
                },
            );
    };

    return (
        <>
            <Head title="Extra beds" />

            <div className="flex flex-1 flex-col gap-6 p-4">
                <PageHeader
                    title="Extra beds"
                    description="The extra beds and mattresses you own, and what a night costs. Staff add them to rooms on the reservation."
                    actions={
                        <Button onClick={() => show(null)}>
                            <Plus data-icon="inline-start" />
                            Add type
                        </Button>
                    }
                />

                <div className="overflow-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-28">
                                    Available
                                </TableHead>
                                <TableHead>Name</TableHead>
                                <TableHead className="text-right">
                                    How many
                                </TableHead>
                                <TableHead className="text-right">
                                    In rooms tonight
                                </TableHead>
                                <TableHead className="text-right">
                                    Per night ({currency.code})
                                </TableHead>
                                <TableHead>Taxes</TableHead>
                                <TableHead className="w-12">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {extraBeds.length === 0 && (
                                <TableRow className="hover:bg-transparent">
                                    <TableCell colSpan={7}>
                                        <EmptyState
                                            icon={BedSingle}
                                            title="No extra beds yet"
                                            description="Add each type you own, such as Extra bed and Extra mattress."
                                        />
                                    </TableCell>
                                </TableRow>
                            )}
                            {extraBeds.map((extraBed) => (
                                <TableRow
                                    key={extraBed.id}
                                    className={
                                        extraBed.active
                                            ? undefined
                                            : 'text-muted-foreground'
                                    }
                                >
                                    <TableCell>
                                        <Switch
                                            size="sm"
                                            checked={extraBed.active}
                                            disabled={busyId === extraBed.id}
                                            aria-label={`Make ${extraBed.name} ${extraBed.active ? 'unavailable' : 'available'}`}
                                            onCheckedChange={(active) =>
                                                toggleActive(extraBed, active)
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="font-medium">
                                        {extraBed.name}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {extraBed.quantity}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {extraBed.assignedTonight}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {extraBed.amount === null ? (
                                            'Free'
                                        ) : (
                                            <MoneyText
                                                amount={extraBed.amount}
                                                currency={currency}
                                                plain
                                            />
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {extraBed.taxNames.join(', ') || (
                                            <span className="text-muted-foreground">
                                                No taxes
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Button
                                            variant="ghost"
                                            size="icon-sm"
                                            aria-label={`Edit ${extraBed.name}`}
                                            onClick={() => show(extraBed)}
                                        >
                                            <Pencil />
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>

            <ExtraBedDialog
                open={open}
                onOpenChange={setOpen}
                extraBed={editing}
                taxes={taxes}
                currency={currency}
            />
        </>
    );
}

ExtraBedsIndex.layout = () => ({
    breadcrumbs: [{ title: 'Extra beds', href: index() }],
});
