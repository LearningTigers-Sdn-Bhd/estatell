import { router, useForm } from '@inertiajs/react';
import { formatDate } from '@/components/pms/date-text';
import { EnumSelect } from '@/components/pms/enum-select';
import type { EnumOption } from '@/components/pms/enum-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { transferPrice } from '@/components/pms/transfer-price';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { clear, set } from '@/routes/reservations/units/transport';

type Row = App.Data.Transportation.TransportLegRowData;
type Route = App.Data.Transfers.TransferRouteData;

/** The Type select's value for "no transfer": saving it removes the leg. */
const NONE = '';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    row: Row;
    /** The type a new transfer or part starts with (In package on a partner lodge's stay), or none picked. */
    newChargeType: App.Enums.TransportChargeType | null;
    /** The property's available road routes. Every route runs both ways. */
    routes: Route[];
    chargeTypes: EnumOption[];
    currency: App.Data.Property.CurrencyData | null;
};

/**
 * Set or remove one road leg (Transfer in or Transfer out) of a room from the Transport tab, or one part of a transfer
 * in parts: the type, the route, the pick-up time, and the optional flight, bags, note and handover. "No transfer"
 * removes it; removing a part moves the parts after it down. The handover shows on part 2 on, and on a Transfer in,
 * where guests may come off another lodge's van. See docs/24-transportation/06-legs.md#transport-tab and
 * docs/24-transportation/11-multi-leg-transfers.md.
 */
export function RoadLegDialog(props: Props) {
    return <RoadLegForm key={useFreshOnOpen(props.open)} {...props} />;
}

function RoadLegForm({
    open,
    onOpenChange,
    reservationId,
    row,
    newChargeType,
    routes,
    chargeTypes,
    currency,
}: Props) {
    const form = useForm({
        charge_type: (row.chargeType ?? newChargeType ?? NONE) as string,
        transport_route_id:
            row.routeId === null
                ? routes.length === 1
                    ? String(routes[0].id)
                    : ''
                : String(row.routeId),
        time: row.time ?? '',
        flight_number: row.flightNumber ?? '',
        bags: row.bags === null ? '' : String(row.bags),
        note: row.note ?? '',
        part: row.part,
        handover_note: row.handoverNote ?? '',
    });
    const showsHandover = row.part > 1 || row.direction === 'in';
    const partTitle = row.partCount > 1 ? `, part ${row.part}` : '';
    const route = routes.find(
        (candidate) => String(candidate.id) === form.data.transport_route_id,
    );
    const params = {
        reservation: reservationId,
        unit: row.unitId,
        mode: row.mode,
        direction: row.direction,
    };

    const submit = () => {
        const options = {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        };

        if (form.data.charge_type === NONE) {
            if (row.chargeType === null) {
                onOpenChange(false);

                return;
            }

            router.delete(
                clear.url(params, { query: { part: row.part } }),
                options,
            );

            return;
        }

        form.put(set.url(params), options);
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={`${row.directionLabel}${partTitle} · ${row.unitLabel}`}
            description={formatDate(row.date)}
            errors={form.errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel={
                form.data.charge_type === NONE ? 'Save' : 'Save transfer'
            }
            processing={form.processing}
        >
            <Field data-invalid={!!form.errors.charge_type}>
                <FieldLabel htmlFor="road-leg-type">Type</FieldLabel>
                <EnumSelect
                    id="road-leg-type"
                    name="charge_type"
                    options={[
                        { value: NONE, label: 'No transfer' },
                        ...chargeTypes.map((type) => ({
                            ...type,
                            description: transferPrice(
                                route,
                                type.value,
                                currency,
                            ),
                        })),
                    ]}
                    value={form.data.charge_type}
                    onValueChange={(value) =>
                        form.setData('charge_type', value)
                    }
                    aria-invalid={!!form.errors.charge_type}
                />
                <FieldError>{form.errors.charge_type}</FieldError>
            </Field>
            {form.data.charge_type !== NONE && (
                <>
                    <Field data-invalid={!!form.errors.transport_route_id}>
                        <FieldLabel htmlFor="road-leg-route">Route</FieldLabel>
                        <SearchableSelect
                            id="road-leg-route"
                            name="transport_route_id"
                            placeholder="Pick a route"
                            options={routes.map((candidate) => ({
                                value: String(candidate.id),
                                label: candidate.name,
                                description: candidate.place,
                            }))}
                            value={form.data.transport_route_id}
                            onValueChange={(value) =>
                                form.setData('transport_route_id', value)
                            }
                            invalid={!!form.errors.transport_route_id}
                            clearable={false}
                        />
                        {routes.length === 0 && (
                            <FieldDescription>
                                No road routes yet. Add one in Settings,
                                Transportation.
                            </FieldDescription>
                        )}
                        <FieldError>
                            {form.errors.transport_route_id}
                        </FieldError>
                    </Field>
                    <div className="grid grid-cols-2 gap-4">
                        <Field data-invalid={!!form.errors.time}>
                            <FieldLabel htmlFor="road-leg-time">
                                Pick-up time
                            </FieldLabel>
                            <Input
                                id="road-leg-time"
                                type="time"
                                value={form.data.time}
                                onChange={(event) =>
                                    form.setData('time', event.target.value)
                                }
                                aria-invalid={!!form.errors.time}
                            />
                            <FieldError>{form.errors.time}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.flight_number}>
                            <FieldLabel htmlFor="road-leg-flight">
                                Flight (optional)
                            </FieldLabel>
                            <Input
                                id="road-leg-flight"
                                maxLength={10}
                                placeholder="e.g. AK 6231"
                                value={form.data.flight_number}
                                onChange={(event) =>
                                    form.setData(
                                        'flight_number',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!form.errors.flight_number}
                            />
                            <FieldError>{form.errors.flight_number}</FieldError>
                        </Field>
                        <Field data-invalid={!!form.errors.bags}>
                            <FieldLabel htmlFor="road-leg-bags">
                                Bags (optional)
                            </FieldLabel>
                            <Input
                                id="road-leg-bags"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                max={99}
                                value={form.data.bags}
                                onChange={(event) =>
                                    form.setData('bags', event.target.value)
                                }
                                aria-invalid={!!form.errors.bags}
                            />
                            <FieldError>{form.errors.bags}</FieldError>
                        </Field>
                    </div>
                    <Field data-invalid={!!form.errors.note}>
                        <FieldLabel htmlFor="road-leg-note">
                            Note (optional)
                        </FieldLabel>
                        <Input
                            id="road-leg-note"
                            maxLength={200}
                            placeholder="e.g. 2 surfboards"
                            value={form.data.note}
                            onChange={(event) =>
                                form.setData('note', event.target.value)
                            }
                            aria-invalid={!!form.errors.note}
                        />
                        <FieldError>{form.errors.note}</FieldError>
                    </Field>
                    {showsHandover && (
                        <Field data-invalid={!!form.errors.handover_note}>
                            <FieldLabel htmlFor="road-leg-handover">
                                Handover (optional)
                            </FieldLabel>
                            <Input
                                id="road-leg-handover"
                                maxLength={200}
                                placeholder="e.g. Meet at Mile 32 Shell station, 11:30"
                                value={form.data.handover_note}
                                onChange={(event) =>
                                    form.setData(
                                        'handover_note',
                                        event.target.value,
                                    )
                                }
                                aria-invalid={!!form.errors.handover_note}
                            />
                            <FieldDescription>
                                Where this driver collects the guests from the
                                one before.
                            </FieldDescription>
                            <FieldError>{form.errors.handover_note}</FieldError>
                        </Field>
                    )}
                </>
            )}
        </FormOverlay>
    );
}
