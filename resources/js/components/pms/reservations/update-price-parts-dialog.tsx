import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { MoneyText } from '@/components/pms/money-text';
import { useUnitPreview } from '@/components/pms/reservations/use-unit-preview';
import { KEEP_OPTIONS } from '@/components/pms/use-form-options';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Skeleton } from '@/components/ui/skeleton';
import { Textarea } from '@/components/ui/textarea';
import { priceParts } from '@/routes/reservations';
import { preview as previewRoute } from '@/routes/reservations/price-parts';

type Preview = App.Data.Packages.PricePartsUpdatePreviewData;
type Row = App.Data.Packages.PricePartsUpdateRowData;
type Currency = App.Data.Property.CurrencyData | null;

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    reservationId: number;
    currency: Currency;
};

function UpdateRow({ row, currency }: { row: Row; currency: Currency }) {
    const parts = Object.entries(row.parts);

    return (
        <li className="flex flex-col gap-1 p-3">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="font-medium">{row.label}</span>
                {row.newTotal !== null && row.oldTotal !== null && (
                    <span className="tabular-nums">
                        <MoneyText
                            amount={row.oldTotal}
                            currency={currency}
                            plain
                        />
                        {' → '}
                        <MoneyText
                            amount={row.newTotal}
                            currency={currency}
                            plain
                        />
                    </span>
                )}
            </div>
            {row.note !== null ? (
                <span
                    className={
                        row.refused
                            ? 'text-destructive'
                            : 'text-muted-foreground'
                    }
                >
                    {row.note}
                </span>
            ) : (
                <span className="text-muted-foreground">
                    {parts.length === 0
                        ? 'No parts: the whole price is your own.'
                        : parts.map(([name, amount], index) => (
                              <span key={name}>
                                  {index > 0 && ' · '}
                                  {name}{' '}
                                  <MoneyText
                                      amount={amount}
                                      currency={currency}
                                      plain
                                  />
                              </span>
                          ))}
                    {row.charged && ' · charged again on the business date'}
                </span>
            )}
        </li>
    );
}

function UpdatePricePartsForm({
    open,
    onOpenChange,
    reservationId,
    currency,
}: Props) {
    const key = { reservation: reservationId };
    const { preview } = useUnitPreview<Preview>(previewRoute.url(key), open);
    const form = useForm({ reason: '' });
    const errors = form.errors as Record<string, string>;
    const difference = preview?.difference ?? null;

    const submit = () => {
        form.transform((data) => ({ ...data, difference }));
        form.post(priceParts.url(key), {
            preserveScroll: true,
            except: KEEP_OPTIONS,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            size="lg"
            open={open}
            onOpenChange={onOpenChange}
            title="Update price parts"
            description="Splits this booking's packages as the Pricing tab does now. The price before tax stays; the tax changes."
            errors={errors}
            onSubmit={submit}
            submitLabel="Update"
            processing={form.processing}
            submitDisabled={
                difference === null || form.data.reason.trim() === ''
            }
        >
            <div className="flex flex-col gap-4 text-sm">
                {preview === null ? (
                    <Skeleton className="h-24 w-full" />
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {preview.rows.map((row, index) => (
                            <UpdateRow
                                key={index}
                                row={row}
                                currency={currency}
                            />
                        ))}
                        <li className="flex items-baseline justify-between gap-2 bg-muted p-3 font-medium">
                            <span>Difference with tax</span>
                            {difference === null ? (
                                <span className="text-muted-foreground">
                                    Nothing to update
                                </span>
                            ) : (
                                <MoneyText
                                    amount={difference}
                                    currency={currency}
                                />
                            )}
                        </li>
                    </ul>
                )}
                <Field data-invalid={!!errors.reason}>
                    <FieldLabel htmlFor="price-parts-reason">Reason</FieldLabel>
                    <Textarea
                        id="price-parts-reason"
                        placeholder="e.g. Tax was charged on tours by others"
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        maxLength={500}
                        rows={2}
                        aria-invalid={!!errors.reason}
                    />
                    <FieldError>{errors.reason}</FieldError>
                </Field>
            </div>
        </FormOverlay>
    );
}

/**
 * Update price parts, from More on the reservation page: every package room and tour of the reservation with its total
 * now and after. The server works out each row. See docs/09-packages/06-price-parts.md#update-price-parts.
 */
export function UpdatePricePartsDialog(props: Props) {
    return <UpdatePricePartsForm key={useFreshOnOpen(props.open)} {...props} />;
}
