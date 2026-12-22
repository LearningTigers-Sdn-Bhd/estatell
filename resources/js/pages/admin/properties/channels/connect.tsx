import { Head, Link, useForm, useHttp } from '@inertiajs/react';
import { ArrowRight, CircleCheck, CircleX } from 'lucide-react';
import { useState } from 'react';
import { ConnectRail } from '@/components/pms/channels/connect-rail';
import { ContractField } from '@/components/pms/channels/contract-field';
import { FormActions } from '@/components/pms/form-actions';
import { PageHeader } from '@/components/pms/page-header';
import { Stepper } from '@/components/pms/stepper';
import { Workspace } from '@/components/pms/workspace';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { dashboard } from '@/routes/admin';
import {
    index,
    channels as channelsTab,
    show,
} from '@/routes/admin/properties';
import { test } from '@/routes/admin/properties/channels';
import { store } from '@/routes/admin/properties/channels/connections';

type Connect = App.Data.Channels.ChannelConnectPageData;
type Field = App.Data.Channels.ChannelConnectFieldData;
type Values = Record<string, string | boolean | number | null>;
type TestResult = { ok: boolean; message: string };

/** The fields a contract OTA needs before its contracts can be read. */
const LOGIN_FIELDS = ['user', 'password'];

const STEPS = ['Connect', 'Map', 'Activate'];

export default function ChannelConnect({
    property,
    connect,
}: {
    property: { code: string; name: string };
    connect: Connect;
}) {
    const form = useForm<{ ota_channel_id: number; settings: Values }>({
        ota_channel_id: connect.otaChannelId,
        settings: connect.values,
    });
    const check = useHttp<{ settings: Values }, TestResult>(
        test({ property: property.code, otaChannel: connect.otaChannelId }),
        { settings: connect.values },
    );
    const [result, setResult] = useState<TestResult | null>(null);
    const values = form.data.settings;
    const hotelKey = connect.usesContract
        ? 'hotel_code'
        : (connect.fields.find(
              (field) => field.required && field.type !== 'password',
          )?.name ?? 'hotel_id');
    const hotelId = String(values[hotelKey] ?? '');

    const setValue = (name: string, value: string | boolean) => {
        setResult(null);
        form.setData('settings', {
            ...values,
            // A contract belongs to the login it was read with, so a changed login drops it.
            ...(connect.usesContract &&
                LOGIN_FIELDS.includes(name) && {
                    hotel_code: null,
                    contract_sequence: null,
                    incoming_office_code: null,
                }),
            [name]: value,
        });
    };

    const setContract = (
        contract: App.Data.Channels.ChannelContractData | null,
    ) => {
        setResult(null);
        form.setData((data) => ({
            ...data,
            settings: {
                ...data.settings,
                hotel_code: contract?.hotelCode ?? null,
                contract_sequence: contract?.contractSequence ?? null,
                incoming_office_code: contract?.incomingOfficeCode ?? null,
            },
        }));
    };

    const runTest = () => {
        setResult(null);
        check.transform(() => ({ settings: values }));
        check
            .submit()
            .then(setResult)
            .catch(() =>
                setResult({
                    ok: false,
                    message: connect.usesContract
                        ? 'The test could not run. Check the login and the contract, then try again.'
                        : 'The test could not run. Check the hotel ID and try again.',
                }),
            );
    };

    const isHidden = (field: Field) =>
        field.hiddenWhenField !== null &&
        values[field.hiddenWhenField] === field.hiddenWhenValue;

    const renderField = (field: Field) =>
        isHidden(field) ? null : (
            <ConnectField
                key={field.name}
                field={field}
                value={values[field.name]}
                error={
                    (form.errors as Record<string, string | undefined>)[
                        `settings.${field.name}`
                    ]
                }
                onChange={(value) => setValue(field.name, value)}
            />
        );
    const isLogin = (field: Field) =>
        connect.usesContract && LOGIN_FIELDS.includes(field.name);
    const login = {
        user: String(values.user ?? ''),
        password: String(values.password ?? ''),
    };

    return (
        <>
            <Head title={`Connect ${connect.otaName}`} />

            <form
                className="flex min-h-0 flex-1 flex-col"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post(store(property.code).url);
                }}
            >
                <div
                    scroll-region=""
                    className="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto p-4 lg:overflow-hidden"
                >
                    <PageHeader
                        title={`Connect ${connect.otaName}`}
                        description={property.name}
                        back={{
                            href: channelsTab(property.code),
                            label: 'Channels',
                        }}
                        actions={
                            <Stepper
                                steps={STEPS}
                                current={0}
                                label="Connect steps"
                            />
                        }
                    />

                    <Workspace
                        asideLabel="OTA lists reference"
                        aside={
                            <ConnectRail
                                code={property.code}
                                connect={connect}
                                hotelId={hotelId}
                            />
                        }
                    >
                        <div className="flex flex-col gap-6 p-3">
                            <FieldGroup>
                                {connect.usesContract && (
                                    <>
                                        {connect.fields
                                            .filter(isLogin)
                                            .map(renderField)}
                                        <ContractField
                                            key={`${login.user}|${login.password}`}
                                            property={property.code}
                                            otaChannelId={connect.otaChannelId}
                                            otaName={connect.otaName}
                                            login={login}
                                            onChange={setContract}
                                        />
                                    </>
                                )}
                                {connect.fields
                                    .filter((field) => !isLogin(field))
                                    .map(renderField)}
                            </FieldGroup>

                            <p className="text-sm text-muted-foreground">
                                Before testing: sign in to the {connect.otaName}{' '}
                                extranet with the login in the rail, and choose
                                our channel manager as the connectivity
                                provider.
                            </p>

                            <div className="flex flex-col items-start gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={
                                        check.processing ||
                                        hotelId.trim() === ''
                                    }
                                    focusableWhenDisabled
                                    onClick={runTest}
                                >
                                    {check.processing && (
                                        <Spinner data-icon="inline-start" />
                                    )}
                                    Test connection
                                </Button>
                                {result && (
                                    <Alert
                                        variant={
                                            result.ok
                                                ? 'default'
                                                : 'destructive'
                                        }
                                    >
                                        {result.ok ? (
                                            <CircleCheck />
                                        ) : (
                                            <CircleX />
                                        )}
                                        <AlertDescription>
                                            {result.message}
                                        </AlertDescription>
                                    </Alert>
                                )}
                            </div>
                        </div>
                    </Workspace>
                </div>

                <FormActions fixed>
                    <Link
                        href={channelsTab(property.code)}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Cancel
                    </Link>
                    <Button
                        type="submit"
                        disabled={form.processing || hotelId.trim() === ''}
                        focusableWhenDisabled
                    >
                        {form.processing && (
                            <Spinner data-icon="inline-start" />
                        )}
                        Next: map
                        {!form.processing && (
                            <ArrowRight data-icon="inline-end" />
                        )}
                    </Button>
                </FormActions>
            </form>
        </>
    );
}

function ConnectField({
    field,
    value,
    error,
    onChange,
}: {
    field: Field;
    value: string | boolean | number | null | undefined;
    error: string | undefined;
    onChange: (value: string | boolean) => void;
}) {
    const id = `connect-${field.name}`;

    if (field.type === 'boolean') {
        return (
            <Field orientation="horizontal">
                <Switch
                    id={id}
                    name={field.name}
                    checked={value === true}
                    onCheckedChange={onChange}
                />
                <div className="flex flex-col gap-1">
                    <FieldLabel htmlFor={id}>{field.label}</FieldLabel>
                    {field.hint && (
                        <FieldDescription>{field.hint}</FieldDescription>
                    )}
                </div>
            </Field>
        );
    }

    if (field.type === 'select') {
        const items = field.options.map((option) => ({
            value: option,
            label: option,
        }));

        return (
            <Field>
                <FieldLabel htmlFor={id}>{field.label}</FieldLabel>
                <Select
                    name={field.name}
                    items={items}
                    value={String(value ?? field.default ?? '')}
                    onValueChange={(next) => onChange(next as string)}
                >
                    <SelectTrigger id={id} className="w-full">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectGroup>
                            {items.map((item) => (
                                <SelectItem key={item.value} value={item.value}>
                                    {item.label}
                                </SelectItem>
                            ))}
                        </SelectGroup>
                    </SelectContent>
                </Select>
                {field.hint && (
                    <FieldDescription>{field.hint}</FieldDescription>
                )}
                <FieldError>{error}</FieldError>
            </Field>
        );
    }

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>
                {field.label}
                {field.required && (
                    <span aria-hidden className="text-destructive">
                        *
                    </span>
                )}
            </FieldLabel>
            <Input
                id={id}
                name={field.name}
                type={field.type === 'password' ? 'password' : 'text'}
                autoComplete="off"
                value={String(value ?? '')}
                placeholder={field.placeholder ?? undefined}
                aria-invalid={!!error}
                onChange={(event) => onChange(event.target.value)}
            />
            {field.hint && <FieldDescription>{field.hint}</FieldDescription>}
            <FieldError>{error}</FieldError>
        </Field>
    );
}

ChannelConnect.layout = (props: {
    property: { code: string; name: string };
    connect: Connect;
}) => ({
    variant: 'fixed',
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'Properties', href: index() },
        { title: props.property.name, href: show(props.property.code) },
        { title: 'Channels', href: channelsTab(props.property.code) },
        { title: `Connect ${props.connect.otaName}` },
    ],
});
