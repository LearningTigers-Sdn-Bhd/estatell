import { router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Eye,
    PanelTop,
    RectangleHorizontal,
    TableProperties,
} from 'lucide-react';
import { Fragment, useEffect, useRef, useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import type { EnumOption } from '@/components/pms/enum-select';
import { MultiCombobox } from '@/components/pms/multi-combobox';
import { PanelHeading } from '@/components/pms/panel-heading';
import { RegistrationCardSample } from '@/components/pms/registration-card/registration-card-sample';
import { Workspace } from '@/components/pms/workspace';
import { Button } from '@/components/ui/button';
import {
    Field as FormField,
    FieldDescription,
    FieldLabel,
} from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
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
import { update } from '@/routes/settings/registration-card/fields';

type Header = App.Enums.RegistrationCardHeader;
type Field = App.Data.Registration.RegistrationCardFieldData;
type PriceSource = App.Data.Registration.RegistrationCardPriceSourceData;

const headerIcons: Record<Header, typeof PanelTop> = {
    compact: RectangleHorizontal,
    normal: PanelTop,
};

const toVisibilities = (fields: Field[]) =>
    Object.fromEntries(fields.map((field) => [field.field, field.visibility]));

const toHiding = (sources: PriceSource[]) =>
    sources
        .filter((source) => source.hidesPrices)
        .map((source) => source.value);

export function RegistrationCardLayoutForm({
    look,
    header: savedHeader,
    headers,
    fields,
    priceSources,
    propertyName,
}: {
    look: App.Data.Property.PrintLookData;
    header: App.Enums.RegistrationCardHeader;
    headers: (EnumOption & { description: string })[];
    fields: Field[];
    priceSources: PriceSource[];
    propertyName: string;
}) {
    const [visibilities, setVisibilities] = useState(() =>
        toVisibilities(fields),
    );
    const [order, setOrder] = useState(() =>
        fields.map((field) => field.field),
    );
    const [header, setHeader] = useState(savedHeader);
    // The booking sources whose cards start without prices.
    const [hiding, setHiding] = useState(() => toHiding(priceSources));
    const [saving, setSaving] = useState(false);
    // Bumped when the last save finishes, so the effect below re-reads the server copy.
    const [settled, setSettled] = useState(0);
    // Counts edits. A save is current only if no edit came after it was sent.
    const edits = useRef(0);
    const saved = useRef(0);
    const timer = useRef<ReturnType<typeof setTimeout>>(undefined);

    const byName = new Map(fields.map((field) => [field.field, field]));
    const ordered = order.flatMap((name) => byName.get(name) ?? []);

    // The server copy is the truth once every edit is saved, so a refused change snaps back.
    useEffect(() => {
        if (edits.current !== saved.current) {
            return;
        }

        setVisibilities(toVisibilities(fields));
        setOrder(fields.map((field) => field.field));
        setHeader(savedHeader);
        setHiding(toHiding(priceSources));
    }, [fields, savedHeader, priceSources, settled]);

    useEffect(() => () => clearTimeout(timer.current), []);

    // Saves 300 ms after the last change, so a burst of clicks is one request.
    const queueSave = (
        nextVisibilities: Record<string, string>,
        nextOrder: string[],
        nextHeader: Header,
        nextHiding: string[] = hiding,
    ) => {
        const edit = ++edits.current;

        clearTimeout(timer.current);
        timer.current = setTimeout(() => {
            setSaving(true);
            router.put(
                update.url(),
                {
                    fields: nextVisibilities,
                    order: nextOrder,
                    header: nextHeader,
                    price_hidden_source_ids: nextHiding,
                },
                {
                    preserveScroll: true,
                    preserveState: true,
                    onError: () =>
                        toast.add({
                            title: 'The change could not be saved. Try again.',
                            type: 'error',
                        }),
                    onFinish: () => {
                        saved.current = Math.max(saved.current, edit);
                        setSaving(edits.current !== saved.current);
                        setSettled((count) => count + 1);
                    },
                },
            );
        }, 300);
    };

    const setVisibility = (field: string, visibility: string) => {
        const next = { ...visibilities, [field]: visibility };

        setVisibilities(next);
        queueSave(next, order, header);
    };

    const chooseHeader = (next: Header) => {
        setHeader(next);
        queueSave(visibilities, order, next);
    };

    const chooseHiding = (next: string[]) => {
        setHiding(next);
        queueSave(visibilities, order, header, next);
    };

    // A field moves only inside its group, so the sections keep their order.
    const move = (index: number, step: -1 | 1) => {
        const next = [...order];
        [next[index], next[index + step]] = [next[index + step], next[index]];

        setOrder(next);
        queueSave(visibilities, next, header);
    };
    const canMove = (index: number, step: -1 | 1) =>
        ordered[index + step]?.group === ordered[index].group;

    const showsAnyPrice = fields.some(
        (field) =>
            field.group === 'prices' && visibilities[field.field] !== 'hidden',
    );

    const requiredCell = (field: Field) => {
        const visibility = visibilities[field.field];

        if (field.displayOnly || visibility === 'hidden') {
            return <span className="text-muted-foreground">–</span>;
        }

        if (!field.canRequire) {
            return (
                <span className="text-muted-foreground">
                    {visibility === 'required' ? 'Always' : 'Never'}
                </span>
            );
        }

        return (
            <Switch
                size="sm"
                checked={visibility === 'required'}
                aria-label={`Require ${field.label}`}
                onCheckedChange={(required) =>
                    setVisibility(
                        field.field,
                        required ? 'required' : 'optional',
                    )
                }
            />
        );
    };

    return (
        <Workspace
            asideLabel="Preview"
            asideWidth="wide"
            aside={
                <section className="flex flex-col gap-4">
                    <PanelHeading
                        icon={Eye}
                        title="Preview"
                        description="The card with sample guest details. Fonts and footer come from Print configuration."
                    />
                    <RegistrationCardSample
                        look={look}
                        header={header}
                        fields={ordered}
                        visibilities={visibilities}
                        propertyName={propertyName}
                    />
                </section>
            }
        >
            <section className="flex flex-col gap-5">
                <PanelHeading
                    icon={TableProperties}
                    title="Layout"
                    description="Choose what the registration card shows and which guest details are required."
                    actions={
                        <p
                            role="status"
                            className="flex items-center gap-2 text-sm text-muted-foreground"
                        >
                            {saving ? (
                                <>
                                    <Spinner />
                                    Saving…
                                </>
                            ) : (
                                'Changes save automatically.'
                            )}
                        </p>
                    }
                />
                <ChoiceCards
                    id="header"
                    legend="Header"
                    choices={headers.map((option) => ({
                        ...option,
                        icon: headerIcons[option.value as Header],
                    }))}
                    value={header}
                    onValueChange={(next) => chooseHeader(next as Header)}
                />
                <div className="overflow-auto rounded-xl border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="w-28">
                                    Visibility
                                </TableHead>
                                <TableHead>Field</TableHead>
                                <TableHead className="w-28">Required</TableHead>
                                <TableHead className="w-24 text-right">
                                    Order
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {ordered.map((field, index) => (
                                <Fragment key={field.field}>
                                    {(index === 0 ||
                                        ordered[index - 1].group !==
                                            field.group) && (
                                        <TableRow className="bg-muted/50 hover:bg-muted/50">
                                            <TableCell
                                                colSpan={4}
                                                className="text-xs font-medium text-muted-foreground"
                                            >
                                                {field.groupLabel}
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    <TableRow>
                                        <TableCell>
                                            <Switch
                                                size="sm"
                                                checked={
                                                    visibilities[
                                                        field.field
                                                    ] !== 'hidden'
                                                }
                                                disabled={!field.canHide}
                                                aria-label={`Show ${field.label} on the card`}
                                                onCheckedChange={(visible) =>
                                                    setVisibility(
                                                        field.field,
                                                        !visible
                                                            ? 'hidden'
                                                            : field.displayOnly
                                                              ? 'required'
                                                              : 'optional',
                                                    )
                                                }
                                            />
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex min-w-0 flex-col gap-0.5">
                                                <span className="font-medium">
                                                    {field.label}
                                                </span>
                                                {field.note && (
                                                    <span className="text-xs text-muted-foreground">
                                                        {field.note}
                                                    </span>
                                                )}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            {requiredCell(field)}
                                        </TableCell>
                                        <TableCell>
                                            <div className="flex justify-end">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Move ${field.label} up`}
                                                    disabled={
                                                        !canMove(index, -1)
                                                    }
                                                    onClick={() =>
                                                        move(index, -1)
                                                    }
                                                >
                                                    <ArrowUp />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon-sm"
                                                    aria-label={`Move ${field.label} down`}
                                                    disabled={
                                                        !canMove(index, 1)
                                                    }
                                                    onClick={() =>
                                                        move(index, 1)
                                                    }
                                                >
                                                    <ArrowDown />
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                </Fragment>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <FormField>
                    <FieldLabel htmlFor="price-hidden-sources">
                        Hide prices for these booking sources
                    </FieldLabel>
                    <MultiCombobox
                        id="price-hidden-sources"
                        name="price_hidden_source_ids"
                        items={priceSources.map((source) => ({
                            value: source.value,
                            label: source.label,
                            description: source.isActive
                                ? undefined
                                : 'Turned off',
                        }))}
                        value={hiding}
                        onValueChange={chooseHiding}
                        placeholder="Choose booking sources"
                        emptyLabel="No matching booking sources."
                    />
                    <FieldDescription>
                        {showsAnyPrice
                            ? 'Cards for these bookings start without prices. Staff can change it for one card before it is signed.'
                            : 'Both prices are off in the table above, so no card shows them now.'}
                    </FieldDescription>
                </FormField>
            </section>
        </Workspace>
    );
}
