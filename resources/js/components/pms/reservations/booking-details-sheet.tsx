import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CreditOverrideField } from '@/components/pms/city-ledger/credit-override-field';
import { CompanySelect } from '@/components/pms/company-select';
import { FormOverlay } from '@/components/pms/form-overlay';
import { sourceSelectOptions } from '@/components/pms/reservations/booking-source-options';
import { eachPaysHint } from '@/components/pms/reservations/each-pays-hint';
import { RecordSelectField } from '@/components/pms/reservations/record-select-field';
import { SearchableSelect } from '@/components/pms/searchable-select';
import {
    KEEP_OPTIONS,
    useFormOptions,
} from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/reservations/booking-details';

type Reservation = App.Data.Reservations.ReservationData;
type Company = App.Data.CityLedger.CompanyOptionData;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservation: Reservation;
    options?: App.Data.Reservations.BookingDetailsOptionsData;
    companies?: Company[];
    salesPeople?: App.Data.Reservations.SalesPersonOptionData[];
    marketSegments?: App.Data.Reservations.MarketSegmentData[];
    /** True when the property has any market segment, so the field shows. */
    hasMarketSegments: boolean;
    canViewCompany: boolean;
    canOverrideCredit: boolean;
};

const idText = (id: number | null) => (id === null ? '' : String(id));

/** The Active companies, with the booking's own one kept when it is Suspended, so the pick still shows. */
function companiesWithCurrent(
    companies: Company[],
    { companyId, companyName }: Reservation,
): Company[] {
    if (
        companyId === null ||
        companies.some((company) => company.id === companyId)
    ) {
        return companies;
    }

    return [
        {
            id: companyId,
            name: companyName ?? '',
            marketLabel: null,
            paysCollectedTaxes: false,
        },
        ...companies,
    ];
}

function BookingDetailsForm({
    open,
    onOpenChange,
    reservation,
    options,
    companies,
    salesPeople,
    marketSegments,
    hasMarketSegments,
    canViewCompany,
    canOverrideCredit,
}: Props) {
    const loaded =
        options !== undefined &&
        companies !== undefined &&
        salesPeople !== undefined &&
        marketSegments !== undefined;

    useFormOptions(open, loaded, [
        'bookingDetailsOptions',
        'companies',
        'salesPeople',
        'marketSegments',
    ]);

    // What the page showed when the Sheet opened.
    const [initial] = useState({
        booking_source_id: String(reservation.bookingSourceId),
        external_reference: reservation.externalReference ?? '',
        company_id: idText(reservation.companyId),
        sales_person_id: idText(reservation.salesPersonId),
        market_segment_id: idText(reservation.marketSegmentId),
    });
    const form = useForm({ ...initial, credit_override_reason: '' });
    const { data, errors } = form;
    const companyChoices = companiesWithCurrent(companies ?? [], reservation);
    const sourceType = options?.sources.find(
        (source) => String(source.id) === data.booking_source_id,
    )?.type;

    const submit = () => {
        // Only the changed fields, so a change someone else made meanwhile to another field is not undone.
        form.transform(({ credit_override_reason, ...values }) => ({
            ...Object.fromEntries(
                Object.entries(values).filter(
                    ([field, value]) =>
                        value !== initial[field as keyof typeof initial],
                ),
            ),
            credit_override_reason,
        }));
        form.put(update.url({ reservation: reservation.id }), {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="sheet"
            open={open}
            onOpenChange={onOpenChange}
            title="Edit booking details"
            description={reservation.reference}
            errors={errors}
            dirty={form.isDirty}
            onSubmit={submit}
            submitLabel="Save booking details"
            processing={form.processing}
            loading={!loaded}
        >
            <Field data-invalid={!!errors.booking_source_id}>
                <FieldLabel htmlFor="details-booking_source_id">
                    Source
                </FieldLabel>
                <SearchableSelect
                    id="details-booking_source_id"
                    options={sourceSelectOptions(options?.sources ?? [])}
                    value={data.booking_source_id}
                    onValueChange={(value) =>
                        form.setData('booking_source_id', value)
                    }
                    clearable={false}
                    disabled={options?.sourceLocked}
                    invalid={!!errors.booking_source_id}
                />
                {options?.sourceLocked && (
                    <FieldDescription>
                        {options.referenceLocked
                            ? 'This booking came from the channel manager, so its source and reference cannot change.'
                            : 'This booking came from the Booking Engine, so its source cannot change.'}
                    </FieldDescription>
                )}
                <FieldError>{errors.booking_source_id}</FieldError>
            </Field>
            <Field data-invalid={!!errors.external_reference}>
                <FieldLabel htmlFor="details-external_reference">
                    External reference
                </FieldLabel>
                <Input
                    id="details-external_reference"
                    value={data.external_reference}
                    onChange={(event) =>
                        form.setData('external_reference', event.target.value)
                    }
                    maxLength={100}
                    placeholder="e.g. the agent's booking number"
                    autoComplete="off"
                    disabled={options?.referenceLocked}
                    aria-invalid={!!errors.external_reference}
                />
                {sourceType === 'ota' && !options?.referenceLocked && (
                    <FieldDescription>
                        Add the OTA booking number if you have it.
                    </FieldDescription>
                )}
                <FieldError>{errors.external_reference}</FieldError>
            </Field>
            {canViewCompany && (
                <Field data-invalid={!!errors.company_id}>
                    <FieldLabel htmlFor="details-company_id">
                        Company
                        {sourceType === 'company' && ' (required)'}
                    </FieldLabel>
                    <CompanySelect
                        id="details-company_id"
                        value={data.company_id}
                        onValueChange={(value) =>
                            form.setData('company_id', value)
                        }
                        companies={companyChoices}
                        disabled={reservation.isClosed}
                        invalid={!!errors.company_id}
                    />
                    <FieldDescription>
                        {reservation.isClosed
                            ? 'This reservation is closed, so its company cannot change.'
                            : (eachPaysHint(
                                  companyChoices.find(
                                      (company) =>
                                          String(company.id) ===
                                          data.company_id,
                                  )?.name,
                                  reservation.billingMode,
                                  'change',
                              ) ??
                              (data.company_id === ''
                                  ? 'Leave empty for no company.'
                                  : 'The company is billed through the master folio.'))}
                    </FieldDescription>
                    <FieldError>{errors.company_id}</FieldError>
                </Field>
            )}
            <CreditOverrideField
                id="details-credit_override_reason"
                error={errors.credit_override_reason}
                canOverride={canOverrideCredit}
                value={data.credit_override_reason}
                onChange={(value) =>
                    form.setData('credit_override_reason', value)
                }
            />
            <RecordSelectField
                id="details-sales_person_id"
                label="Sales person"
                value={data.sales_person_id}
                onValueChange={(value) =>
                    form.setData('sales_person_id', value)
                }
                records={salesPeople ?? []}
                current={
                    reservation.salesPersonId !== null
                        ? {
                              id: reservation.salesPersonId,
                              name: reservation.salesPersonName ?? '',
                          }
                        : null
                }
                error={errors.sales_person_id}
            />
            {(hasMarketSegments || reservation.marketSegmentId !== null) && (
                <RecordSelectField
                    id="details-market_segment_id"
                    label="Market segment"
                    value={data.market_segment_id}
                    onValueChange={(value) =>
                        form.setData('market_segment_id', value)
                    }
                    records={marketSegments ?? []}
                    current={
                        reservation.marketSegmentId !== null
                            ? {
                                  id: reservation.marketSegmentId,
                                  name: reservation.marketSegmentName ?? '',
                              }
                            : null
                    }
                    error={errors.market_segment_id}
                />
            )}
        </FormOverlay>
    );
}

/**
 * Edits the source, External reference, company, sales person and market segment of a booking together, on closed
 * reservations too (the company is then locked). The lists and locks load when the Sheet opens.
 */
export function BookingDetailsSheet(props: Props) {
    return <BookingDetailsForm key={useFreshOnOpen(props.open)} {...props} />;
}
