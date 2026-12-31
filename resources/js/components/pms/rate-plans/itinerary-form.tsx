import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import {
    Table,
    TableBody,
    TableCell,
    TableFooter,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { update } from '@/routes/settings/rate-plans/itinerary';

type RatePlan = App.Data.Rates.RatePlanData;
type Leg = App.Data.Rates.RatePlanPackageLegData;
type Lodge = App.Data.Rates.PackageLodgeOptionData;
type Row = {
    /** A lodge id as text, or THIRD_PARTY. */
    stay_at: string;
    partner_rate_plan_id: string;
    default_nights: string;
    third_party_name: string;
};

const THIRD_PARTY = 'third_party';

/**
 * A package's suggested itinerary: a stay at this lodge, at a partner lodge of the group (booked there on a
 * complimentary plan, at 0.00), or at a third-party hotel (an itinerary row only). The New package booking page starts
 * from it; staff change the dates and nights there. The package price stays the same.
 */
export function ItineraryForm({
    ratePlan,
    legs,
    lodges,
}: {
    ratePlan: RatePlan;
    legs: Leg[];
    lodges: Lodge[];
}) {
    const seller = lodges.find((lodge) => lodge.isSeller);
    const form = useForm<{ legs: Row[] }>({
        legs: legs.map((leg) => ({
            stay_at:
                leg.propertyId === null ? THIRD_PARTY : String(leg.propertyId),
            partner_rate_plan_id:
                leg.partnerRatePlanId === null
                    ? ''
                    : String(leg.partnerRatePlanId),
            default_nights: String(leg.defaultNights),
            third_party_name: leg.thirdPartyName ?? '',
        })),
    });
    const guard = useUnsavedChanges(form.isDirty);
    const rows = form.data.legs;
    const errors = form.errors as Record<string, string | undefined>;
    const stayOptions = [
        ...lodges.map((lodge) => ({
            value: String(lodge.id),
            label: lodge.isSeller ? `${lodge.name} (this lodge)` : lodge.name,
        })),
        { value: THIRD_PARTY, label: 'Third-party hotel' },
    ];
    const lodgeOf = (row: Row) =>
        lodges.find((lodge) => String(lodge.id) === row.stay_at);

    const setRows = (next: Row[]) => form.setData('legs', next);
    const setRow = (index: number, values: Partial<Row>) =>
        setRows(
            rows.map((row, position) =>
                position === index ? { ...row, ...values } : row,
            ),
        );
    const moveRow = (index: number, step: -1 | 1) => {
        const next = [...rows];
        [next[index], next[index + step]] = [next[index + step], next[index]];
        setRows(next);
    };
    const addRow = () =>
        setRows([
            ...rows,
            {
                stay_at:
                    rows.length === 0 && seller
                        ? String(seller.id)
                        : THIRD_PARTY,
                partner_rate_plan_id: '',
                default_nights: '1',
                third_party_name: '',
            },
        ]);

    const save = (onSaved?: () => void) => {
        form.transform((data) => ({
            legs: data.legs.map((row) => ({
                property_id: row.stay_at === THIRD_PARTY ? null : row.stay_at,
                partner_rate_plan_id: row.partner_rate_plan_id || null,
                default_nights: row.default_nights,
                third_party_name:
                    row.stay_at === THIRD_PARTY ? row.third_party_name : null,
            })),
        }));
        form.put(update.url({ ratePlan: ratePlan.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.setDefaults();
                onSaved?.();
            },
        });
    };

    const addButton = (
        <Button type="button" variant="outline" onClick={addRow}>
            <Plus data-icon="inline-start" />
            Add stay
        </Button>
    );

    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                save();
            }}
            className="flex flex-col gap-6"
        >
            {rows.length === 0 ? (
                <EmptyState
                    title="One-lodge package"
                    description="Add stays when the package also stays at a partner lodge of your group or at a third-party hotel. Include one stay at this lodge."
                    action={addButton}
                />
            ) : (
                <div className="overflow-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Stay at</TableHead>
                                <TableHead>Partner plan or hotel</TableHead>
                                <TableHead>Nights</TableHead>
                                <TableHead className="w-32">
                                    <span className="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {rows.map((row, index) => {
                                const lodge = lodgeOf(row);

                                return (
                                    <TableRow key={index}>
                                        <TableCell className="align-top">
                                            <SearchableSelect
                                                aria-label="Stay at"
                                                className="w-60"
                                                options={stayOptions}
                                                value={row.stay_at}
                                                onValueChange={(value) =>
                                                    setRow(index, {
                                                        stay_at: value,
                                                        partner_rate_plan_id:
                                                            '',
                                                    })
                                                }
                                                clearable={false}
                                            />
                                        </TableCell>
                                        <TableCell className="align-top">
                                            {row.stay_at === THIRD_PARTY ? (
                                                <Input
                                                    aria-label="Hotel name"
                                                    className="w-60"
                                                    maxLength={150}
                                                    placeholder="e.g. Hotel in Kota Kinabalu"
                                                    value={row.third_party_name}
                                                    onChange={(event) =>
                                                        setRow(index, {
                                                            third_party_name:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                    aria-invalid={
                                                        !!errors[
                                                            `legs.${index}.third_party_name`
                                                        ]
                                                    }
                                                />
                                            ) : lodge && !lodge.isSeller ? (
                                                <SearchableSelect
                                                    aria-label="Partner plan"
                                                    className="w-60"
                                                    options={lodge.plans}
                                                    value={
                                                        row.partner_rate_plan_id
                                                    }
                                                    placeholder={
                                                        lodge.plans.length === 0
                                                            ? 'No complimentary plan'
                                                            : 'Pick a plan'
                                                    }
                                                    onValueChange={(value) =>
                                                        setRow(index, {
                                                            partner_rate_plan_id:
                                                                value,
                                                        })
                                                    }
                                                    clearable={false}
                                                />
                                            ) : (
                                                <p className="pt-1.5 text-sm text-muted-foreground">
                                                    The package price and folio
                                                    stay here.
                                                </p>
                                            )}
                                            <FieldError>
                                                {
                                                    errors[
                                                        `legs.${index}.third_party_name`
                                                    ]
                                                }
                                            </FieldError>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <InputGroup className="w-28">
                                                <InputGroupInput
                                                    aria-label="Nights"
                                                    type="number"
                                                    min="1"
                                                    max="30"
                                                    inputMode="numeric"
                                                    value={row.default_nights}
                                                    onChange={(event) =>
                                                        setRow(index, {
                                                            default_nights:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                                <InputGroupAddon align="inline-end">
                                                    nights
                                                </InputGroupAddon>
                                            </InputGroup>
                                        </TableCell>
                                        <TableCell className="align-top">
                                            <div className="flex gap-1">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Move up"
                                                    disabled={index === 0}
                                                    onClick={() =>
                                                        moveRow(index, -1)
                                                    }
                                                >
                                                    <ArrowUp />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Move down"
                                                    disabled={
                                                        index ===
                                                        rows.length - 1
                                                    }
                                                    onClick={() =>
                                                        moveRow(index, 1)
                                                    }
                                                >
                                                    <ArrowDown />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Remove stay"
                                                    onClick={() =>
                                                        setRows(
                                                            rows.filter(
                                                                (_, position) =>
                                                                    position !==
                                                                    index,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                        <TableFooter>
                            <TableRow>
                                <TableCell colSpan={4}>
                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <p className="text-sm font-normal whitespace-normal text-muted-foreground">
                                            This lodge holds the whole package
                                            price. A partner lodge books its
                                            nights at 0.00 on a complimentary
                                            plan, so its occupancy counts but
                                            not its revenue. A third-party hotel
                                            is shown on the itinerary only.
                                        </p>
                                        {addButton}
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableFooter>
                    </Table>
                </div>
            )}
            <footer className="flex justify-end gap-2">
                <Button
                    type="submit"
                    disabled={form.processing}
                    focusableWhenDisabled
                >
                    {form.processing && <Spinner data-icon="inline-start" />}
                    Save itinerary
                </Button>
            </footer>
            <UnsavedChangesDialog
                guard={guard}
                name={ratePlan.name}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </form>
    );
}
