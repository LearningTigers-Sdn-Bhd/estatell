import { RegistrationCardPreview } from '@/components/pms/registration-card/registration-card-preview';

type Field = App.Data.Registration.RegistrationCardFieldData;

/** Made-up values, so the preview shows what each line looks like. */
const samples: Record<string, string> = {
    full_name: 'Aisyah Rahman',
    nationality: 'Malaysia',
    identity_document: 'Passport A1234567',
    date_of_birth: '14 Mar 1990',
    gender: 'Female',
    address: '12 Jalan Ampang, Kuala Lumpur',
    phone: '+60 12 345 6789',
    email: 'aisyah@example.com',
    vehicle_plate: 'WXY 1234',
    remarks: 'Late arrival, extra pillow',
    booking_number: 'BK-0142',
    check_in: '12 Jun 2026, 15:00',
    check_out: '15 Jun 2026, 11:00',
    nights: '3',
    guest_count: '2 adults',
    room: 'Deluxe Queen · 204',
    rate_per_night: 'RM 220.00',
    total_charges: 'RM 660.00',
};

/**
 * A rough picture of the registration card, drawn from the unsaved Layout table with sample data.
 */
export function RegistrationCardSample({
    look,
    header,
    fields,
    visibilities,
    propertyName,
}: {
    look: App.Data.Property.PrintLookData;
    header: App.Enums.RegistrationCardHeader;
    fields: Field[];
    visibilities: Record<string, string>;
    propertyName: string;
}) {
    const visible = fields.filter(
        (field) => visibilities[field.field] !== 'hidden',
    );
    const lines = (group: string) =>
        visible
            .filter(
                (field) =>
                    field.group === group &&
                    field.field !== 'marketing_consent',
            )
            .map((field) => ({
                field: field.field,
                label:
                    group === 'guest' &&
                    visibilities[field.field] === 'required'
                        ? `${field.label} *`
                        : field.label,
                value: samples[field.field],
            }));

    return (
        <RegistrationCardPreview
            look={look}
            header={header}
            propertyName={propertyName}
            number="RC-0001"
            guest={lines('guest')}
            stay={lines('stay')}
            prices={lines('prices')}
            offers={
                visible.some((field) => field.field === 'marketing_consent')
                    ? false
                    : null
            }
            terms={
                <div className="flex flex-col gap-1.5" aria-hidden>
                    <span className="h-1.5 w-full rounded-full bg-muted" />
                    <span className="h-1.5 w-11/12 rounded-full bg-muted" />
                    <span className="h-1.5 w-3/5 rounded-full bg-muted" />
                </div>
            }
        />
    );
}
