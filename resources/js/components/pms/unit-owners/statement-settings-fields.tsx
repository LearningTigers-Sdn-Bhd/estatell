import { BadgePercent, Banknote } from 'lucide-react';
import { useId, useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import type { EnumOption } from '@/components/pms/enum-select';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';
import { cn } from '@/lib/utils';
import { update as updateCommission } from '@/routes/settings/unit-owners/ota-commission';
import { update as updateSettings } from '@/routes/settings/unit-owners/statements';

export type SaveSetting = (
    url: string,
    data: Record<string, string | boolean>,
    callbacks: {
        onError?: (errors: Record<string, string>) => void;
        onFinish: () => void;
    },
) => void;

/** The revenue base, the OTA commissions it needs and the default owner share. Each one saves by itself. */
export function StatementSettingsFields({
    settings,
    revenueBases,
    save,
}: {
    settings: App.Data.OwnerStatements.StatementSettingsData;
    revenueBases: EnumOption[];
    save: SaveSetting;
}) {
    const [pendingBase, setPendingBase] = useState<string | null>(null);
    const [baseError, setBaseError] = useState<string>();

    function saveBase(base: string) {
        if (base === settings.revenueBase) return;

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
        <div className="flex flex-col gap-6 px-2">
            <div className="flex flex-col gap-3">
                <ChoiceCards
                    id="owner-revenue-base"
                    legend="Revenue base"
                    choices={revenueBases.map(({ value, label }) => ({
                        value,
                        label,
                        ...(value === 'after_ota'
                            ? {
                                  icon: BadgePercent,
                                  description:
                                      'The commission comes off first, so you and the owner both carry it.',
                              }
                            : {
                                  icon: Banknote,
                                  description:
                                      'Owners share the full room revenue. You carry the commission.',
                              }),
                    }))}
                    value={pendingBase ?? settings.revenueBase}
                    onValueChange={saveBase}
                    disabled={pendingBase !== null}
                    error={baseError}
                />
                <p className="text-sm text-muted-foreground">
                    Applies to statements you issue from now on. Issued
                    statements keep their numbers.
                </p>
            </div>
            {settings.revenueBase === 'after_ota' && (
                <FieldSet>
                    <FieldLegend variant="label">OTA commission</FieldLegend>
                    {settings.otaSources.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            No OTA sources yet.
                        </p>
                    ) : (
                        <div className="divide-y rounded-xl border">
                            {settings.otaSources.map((source) => (
                                <div key={source.id} className="px-3 py-2">
                                    <PercentSetting
                                        label={source.name}
                                        percent={source.percent}
                                        name="percent"
                                        url={updateCommission.url({
                                            bookingSource: source.id,
                                        })}
                                        save={save}
                                    />
                                </div>
                            ))}
                        </div>
                    )}
                </FieldSet>
            )}
            <PercentSetting
                label="Default owner share"
                description="Fills the share when you add a unit. Each unit keeps its own share."
                percent={settings.defaultSharePercent}
                name="default_share_percent"
                url={updateSettings.url()}
                save={save}
            />
        </div>
    );
}

/** A percent on the right of its label. Saves on blur or Enter. */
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
    save: SaveSetting;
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
        <Field
            orientation="horizontal"
            data-invalid={!!error}
            className={cn(
                !description && 'has-[>[data-slot=field-content]]:items-center',
            )}
        >
            <FieldContent>
                <FieldLabel htmlFor={id}>{label}</FieldLabel>
                {description && (
                    <FieldDescription id={`${id}-help`}>
                        {description}
                    </FieldDescription>
                )}
                <FieldError id={`${id}-error`}>{error}</FieldError>
            </FieldContent>
            <InputGroup className="w-28 shrink-0">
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
                    onBlur={(event) => savePercent(event.currentTarget.value)}
                    onChange={() => setError(undefined)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') event.currentTarget.blur();
                    }}
                    className="tabular-nums"
                />
                <InputGroupAddon align="inline-end">
                    <InputGroupText>%</InputGroupText>
                </InputGroupAddon>
            </InputGroup>
        </Field>
    );
}
