import { Form, Head, Link, router, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { SearchableSelect } from '@/components/pms/searchable-select';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Field,
    FieldError,
    FieldGroup,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { cn } from '@/lib/utils';
import { store } from '@/routes/view-as';

type Staff = App.Data.Platform.ViewAsStaffData;
type Reason = { value: string; label: string };

export default function ViewAsShow({
    staff,
    defaultUserId,
    reasons,
    reason: initialReason,
    to,
    blockedTo,
    moneyCorrections,
    opens,
    consent,
    cancelUrl,
    switchFrom,
}: {
    staff: Staff[];
    defaultUserId: number | null;
    reasons: Reason[];
    reason: string;
    to: string | null;
    blockedTo: boolean;
    moneyCorrections: boolean;
    opens: string;
    consent: boolean;
    cancelUrl: string;
    switchFrom: { name: string; code: string } | null;
}) {
    const { property, supportTwoFactor } = usePage().props;
    const [userId, setUserId] = useState(String(defaultUserId ?? ''));
    const [reason, setReason] = useState(initialReason);

    if (!property) {
        return null;
    }

    const userOptions = staff.map((member) => ({
        value: String(member.id),
        label: member.role ? `${member.name} (${member.role})` : member.name,
    }));
    const chosen = staff.find((member) => String(member.id) === userId);
    const blocked = !consent
        ? 'Owner has disabled support access'
        : supportTwoFactor?.required
          ? 'Set up two-factor to view properties as their owner'
          : null;

    return (
        <>
            <Head title={`View as ${property.name}`} />

            <div className="flex flex-1 items-start justify-center p-4 pt-12">
                <Card className="w-full max-w-lg">
                    {/* Pages prefetched in an earlier session may have old features or another user's data. */}
                    <Form
                        {...store.form(property.code)}
                        onSuccess={() => router.flushAll()}
                        className="contents"
                    >
                        {({ processing, errors }) => (
                            <>
                                <CardHeader>
                                    <CardTitle>
                                        {switchFrom
                                            ? `Switch to ${property.name} (${property.code})?`
                                            : `View as ${property.name} (${property.code})`}
                                    </CardTitle>
                                    <CardDescription>
                                        {switchFrom
                                            ? `This ends your session with ${switchFrom.name} (${switchFrom.code}). `
                                            : 'You are signed in as support. '}
                                        The owner is told about{' '}
                                        {switchFrom
                                            ? 'each session'
                                            : 'this session'}
                                        .
                                    </CardDescription>
                                </CardHeader>

                                <CardContent>
                                    <FieldGroup>
                                        {blocked && (
                                            <p
                                                role="alert"
                                                className="flex items-center gap-2 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"
                                            >
                                                <TriangleAlert className="size-4 shrink-0 text-warning" />
                                                {blocked}
                                            </p>
                                        )}

                                        {blockedTo && (
                                            <div
                                                role="alert"
                                                className="flex flex-col items-start gap-3 rounded-lg border border-warning/40 bg-warning/10 px-3 py-2 text-sm"
                                            >
                                                <p className="flex items-center gap-2">
                                                    <TriangleAlert className="size-4 shrink-0 text-warning" />
                                                    {
                                                        "This page isn't available during support access"
                                                    }
                                                </p>
                                                <Button
                                                    type="submit"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        processing ||
                                                        !!blocked ||
                                                        !chosen
                                                    }
                                                    focusableWhenDisabled
                                                >
                                                    Open dashboard instead
                                                </Button>
                                            </div>
                                        )}

                                        <Field data-invalid={!!errors.user}>
                                            <FieldLabel htmlFor="user">
                                                User
                                            </FieldLabel>
                                            <SearchableSelect
                                                id="user"
                                                name="user"
                                                options={userOptions}
                                                value={userId}
                                                onValueChange={setUserId}
                                                disabled={!!blocked}
                                                invalid={!!errors.user}
                                                clearable={false}
                                            />
                                            <FieldError>
                                                {errors.user}
                                            </FieldError>
                                        </Field>

                                        <Field data-invalid={!!errors.reason}>
                                            <FieldLabel>Reason</FieldLabel>
                                            <input
                                                type="hidden"
                                                name="reason"
                                                value={reason}
                                            />
                                            <ToggleGroup
                                                variant="outline"
                                                value={[reason]}
                                                onValueChange={(next) => {
                                                    if (next[0]) {
                                                        setReason(
                                                            String(next[0]),
                                                        );
                                                    }
                                                }}
                                                className="flex-wrap"
                                            >
                                                {reasons.map((option) => (
                                                    <ToggleGroupItem
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </ToggleGroupItem>
                                                ))}
                                            </ToggleGroup>
                                            <FieldError>
                                                {errors.reason}
                                            </FieldError>
                                        </Field>

                                        <Field data-invalid={!!errors.note}>
                                            <FieldLabel htmlFor="note">
                                                Note
                                            </FieldLabel>
                                            <Input
                                                id="note"
                                                name="note"
                                                maxLength={500}
                                                placeholder="Optional"
                                                aria-invalid={!!errors.note}
                                            />
                                            <FieldError>
                                                {errors.note}
                                            </FieldError>
                                        </Field>

                                        <p className="text-sm text-muted-foreground">
                                            Money{' '}
                                            <span className="text-foreground">
                                                {moneyCorrections
                                                    ? 'Refunds and voids allowed by the owner'
                                                    : 'Refunds and voids blocked by the owner'}
                                            </span>
                                        </p>

                                        {to && (
                                            <input
                                                type="hidden"
                                                name="to"
                                                value={to}
                                            />
                                        )}
                                        <p className="text-sm text-muted-foreground">
                                            Opens{' '}
                                            <span className="text-foreground tabular-nums">
                                                {opens}
                                            </span>
                                        </p>
                                    </FieldGroup>
                                </CardContent>

                                <CardFooter className="justify-end gap-2">
                                    <Link
                                        href={cancelUrl}
                                        className={cn(
                                            buttonVariants({
                                                variant: 'outline',
                                            }),
                                        )}
                                    >
                                        Cancel
                                    </Link>
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing || !!blocked || !chosen
                                        }
                                        focusableWhenDisabled
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        {switchFrom
                                            ? 'Switch and view'
                                            : 'View'}{' '}
                                        as {chosen?.name ?? 'user'}
                                    </Button>
                                </CardFooter>
                            </>
                        )}
                    </Form>
                </Card>
            </div>
        </>
    );
}
