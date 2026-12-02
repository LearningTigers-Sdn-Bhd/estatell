import { router } from '@inertiajs/react';
import { useId, useRef, useState } from 'react';
import type { EnumOption } from '@/components/pms/enum-select';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldTitle,
} from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { update as updateCommission } from '@/routes/settings/unit-owners/ota-commission';
import { update as updateSettings } from '@/routes/settings/unit-owners/statements';

type Settings = App.Data.OwnerStatements.StatementSettingsData;
type VisitOptions = NonNullable<Parameters<typeof router.put>[2]>;
type Save = (
    url: string,
    data: Record<string, string>,
    callbacks: Pick<VisitOptions, 'onError'> & { onFinish: () => void },
) => void;

export function StatementSettingsCard({
    settings,
    revenueBases,
}: {
    settings: Settings;
    revenueBases: EnumOption[];
}) {
    const [pendingBase, setPendingBase] = useState<string | null>(null);
    const [baseError, setBaseError] = useState<string>();
    const saves = useRef(Promise.resolve());

    const save: Save = (url, data, callbacks) => {
        // A blur and the next click can save together. Refresh settings in write order.
        saves.current = saves.current.then(
            () =>
                new Promise<void>((resolve) => {
                    router.put(url, data, {
                        async: true,
                        only: ['settings'],
                        preserveScroll: true,
                        onError: callbacks.onError,
                        onFinish: () => {
                            callbacks.onFinish();
                            resolve();
                        },
                    });
                }),
        );
    };

    function saveBase([base]: string[]) {
        if (!base || base === settings.revenueBase) return;

        setPendingBase(base);
        setBaseError(undefined);
        save(
            updateSettings.url(),
            { revenue_base: base },
            {
                onError: (errors) => setBaseError(errors.revenue_base),
                onFinish: () => setPendingBase(null),
            },
        );
    }

    return (
        <Card>
            <CardHeader>
                <CardTitle>
                    <h2>Owner statements</h2>
                </CardTitle>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <Field data-invalid={!!baseError}>
                    <FieldTitle id="owner-revenue-base-label">
                        Revenue base
                    </FieldTitle>
                    <div className="flex flex-wrap items-center gap-2">
                        <ToggleGroup
                            aria-labelledby="owner-revenue-base-label"
                            aria-describedby="owner-revenue-base-help"
                            variant="outline"
                            value={[pendingBase ?? settings.revenueBase]}
                            disabled={pendingBase !== null}
                            onValueChange={saveBase}
                            className="flex-wrap"
                        >
                            {revenueBases.map(({ value, label }) => (
                                <ToggleGroupItem key={value} value={value}>
                                    {label}
                                </ToggleGroupItem>
                            ))}
                        </ToggleGroup>
                        {pendingBase !== null && (
                            <Spinner aria-label="Saving revenue base" />
                        )}
                    </div>
                    <FieldDescription id="owner-revenue-base-help">
                        Before OTA uses full room revenue. After OTA deducts the
                        booking source’s commission. Applies to statements you
                        issue from now on. Issued statements keep their numbers.
                    </FieldDescription>
                    <FieldError>{baseError}</FieldError>
                </Field>
                <PercentSetting
                    label="Default owner share"
                    description="Fills the share when you add a unit. Each unit keeps its own share."
                    percent={settings.defaultSharePercent}
                    name="default_share_percent"
                    url={updateSettings.url()}
                    save={save}
                />
                {settings.revenueBase === 'after_ota' && (
                    <>
                        <Separator />
                        <section
                            className="flex flex-col gap-3"
                            aria-labelledby="ota-commission-heading"
                        >
                            <h3
                                id="ota-commission-heading"
                                className="font-medium"
                            >
                                OTA commission
                            </h3>
                            {settings.otaSources.length === 0 && (
                                <p className="text-muted-foreground">
                                    No OTA sources yet.
                                </p>
                            )}
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                {settings.otaSources.map((source) => (
                                    <PercentSetting
                                        key={source.id}
                                        label={source.name}
                                        percent={source.percent}
                                        name="percent"
                                        url={updateCommission.url({
                                            bookingSource: source.id,
                                        })}
                                        save={save}
                                    />
                                ))}
                            </div>
                        </section>
                    </>
                )}
            </CardContent>
        </Card>
    );
}

function PercentSetting({
    label,
    description,
    percent,
    name,
    url,
    save,
}: {
    label: string;
    description?: string;
    percent: string;
    name: 'default_share_percent' | 'percent';
    url: string;
    save: Save;
}) {
    const id = useId();
    const [pending, setPending] = useState(false);
    const [error, setError] = useState<string>();
    const describedBy = [description && `${id}-help`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    function savePercent(value: string) {
        if (pending || value === percent) return;

        setPending(true);
        setError(undefined);
        save(
            url,
            { [name]: value },
            {
                onError: (errors) => setError(errors[name]),
                onFinish: () => setPending(false),
            },
        );
    }

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <div className="flex items-center gap-2">
                <InputGroup className="w-28">
                    <InputGroupInput
                        key={percent}
                        id={id}
                        type="number"
                        inputMode="decimal"
                        min="0"
                        max="100"
                        step="0.01"
                        defaultValue={percent}
                        readOnly={pending}
                        aria-invalid={!!error}
                        aria-describedby={describedBy || undefined}
                        onBlur={(event) =>
                            savePercent(event.currentTarget.value)
                        }
                        onChange={() => setError(undefined)}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter')
                                event.currentTarget.blur();
                        }}
                        className="tabular-nums"
                    />
                    <InputGroupAddon align="inline-end">
                        <InputGroupText>%</InputGroupText>
                    </InputGroupAddon>
                </InputGroup>
                {pending && <Spinner aria-label={`Saving ${label}`} />}
            </div>
            {description && (
                <FieldDescription id={`${id}-help`}>
                    {description}
                </FieldDescription>
            )}
            <FieldError id={`${id}-error`}>{error}</FieldError>
        </Field>
    );
}
