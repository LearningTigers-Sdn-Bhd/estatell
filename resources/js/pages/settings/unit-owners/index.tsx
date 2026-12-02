import { Head, router } from '@inertiajs/react';
import { Eye, MoreHorizontal, Plus, Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import {
    AddUnitForm,
    EditOwnershipShareForm,
    EndOwnershipForm,
} from '@/components/pms/unit-owners/ownership-forms';
import { StatementSettingsCard } from '@/components/pms/unit-owners/statement-settings-card';
import {
    ArchiveUnitOwnerDialog,
    SignInMessageDialog,
} from '@/components/pms/unit-owners/unit-owner-dialogs';
import { UnitOwnerForm } from '@/components/pms/unit-owners/unit-owner-form';
import { UnitOwnerRow } from '@/components/pms/unit-owners/unit-owner-row';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { profile } from '@/routes/settings';
import { index } from '@/routes/settings/unit-owners';
import { update as updateAmounts } from '@/routes/settings/unit-owners/amounts';
import { reset, resend } from '@/routes/settings/unit-owners/login';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Unit = App.Data.UnitOwners.UnitOwnerUnitData;
type Overlay =
    | { kind: 'edit'; unitOwner: UnitOwner | null }
    | { kind: 'add-unit' | 'archive' | 'message'; unitOwner: UnitOwner }
    | { kind: 'end' | 'share'; unitOwner: UnitOwner; unit: Unit };

export default function UnitOwnersIndex({
    owners,
    rooms,
    kinds,
    genders,
    showAmounts,
    settings,
    revenueBases,
    today,
}: {
    owners: UnitOwner[];
    rooms: App.Data.UnitOwners.UnitOwnerRoomOptionData[];
    kinds: EnumOption[];
    genders: EnumOption[];
    showAmounts: boolean;
    settings: App.Data.OwnerStatements.StatementSettingsData;
    revenueBases: EnumOption[];
    today: string;
}) {
    const [overlay, setOverlay] = useState<Overlay | null>(null);
    const [pendingAmounts, setPendingAmounts] = useState<boolean | null>(null);
    const [resending, setResending] = useState<number | null>(null);
    const [query, setQuery] = useState('');
    const needle = query.trim().toLowerCase();
    const visible = owners.filter(
        (unitOwner) =>
            needle === '' ||
            unitOwner.name.toLowerCase().includes(needle) ||
            (unitOwner.picName ?? '').toLowerCase().includes(needle) ||
            unitOwner.units.some((unit) =>
                unit.roomNumber.toLowerCase().includes(needle),
            ),
    );
    const close = () => setOverlay(null);
    const add = (
        <Button onClick={() => setOverlay({ kind: 'edit', unitOwner: null })}>
            <Plus data-icon="inline-start" />
            Add unit owner
        </Button>
    );

    function saveAmounts(visible: boolean) {
        setPendingAmounts(visible);
        router.put(
            updateAmounts.url(),
            { show_amounts: visible },
            {
                only: ['showAmounts'],
                preserveScroll: true,
                onFinish: () => setPendingAmounts(null),
            },
        );
    }

    function resendInvitation(unitOwner: UnitOwner) {
        setResending(unitOwner.id);
        router.post(
            resend.url({ unitOwner: unitOwner.id }),
            {},
            {
                only: ['owners'],
                preserveScroll: true,
                onFinish: () => setResending(null),
            },
        );
    }

    function resetPassword(unitOwner: UnitOwner) {
        setResending(unitOwner.id);
        router.post(
            reset.url({ unitOwner: unitOwner.id }),
            {},
            {
                only: ['owners'],
                preserveScroll: true,
                onFinish: () => setResending(null),
            },
        );
    }

    return (
        <div className="flex flex-1 flex-col gap-4 p-4">
            <Head title="Unit owners" />
            <PageHeader
                title="Unit owners"
                description="People who own units you run. Each gets a read-only portal login for their own units."
                actions={owners.length > 0 ? add : undefined}
            />
            <div className="flex items-center gap-3 rounded-lg border bg-muted/40 px-4 py-3">
                <span className="hidden size-9 shrink-0 items-center justify-center rounded-lg border bg-background text-muted-foreground sm:flex">
                    <Eye aria-hidden className="size-4" />
                </span>
                <div className="flex min-w-0 flex-1 flex-col gap-0.5">
                    <label
                        htmlFor="unit-owner-show-amounts"
                        className="text-sm font-medium"
                    >
                        Show room amounts to unit owners
                    </label>
                    <p
                        id="unit-owner-amounts-description"
                        className="text-sm text-muted-foreground"
                    >
                        Room revenue before tax and fees. Not a payout.
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    {pendingAmounts !== null && (
                        <Spinner aria-label="Saving amounts visibility" />
                    )}
                    <Switch
                        id="unit-owner-show-amounts"
                        aria-describedby="unit-owner-amounts-description"
                        checked={pendingAmounts ?? showAmounts}
                        disabled={pendingAmounts !== null}
                        onCheckedChange={saveAmounts}
                    />
                </div>
            </div>
            <StatementSettingsCard
                settings={settings}
                revenueBases={revenueBases}
            />
            {owners.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title="No unit owners yet"
                    description="Add the people who own the units you run."
                    action={add}
                />
            ) : (
                <>
                    {owners.length > 6 && (
                        <Input
                            type="search"
                            aria-label="Search unit owners"
                            placeholder="Search owner or unit"
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            className="max-w-xs"
                        />
                    )}
                    <ul
                        aria-label="Unit owners"
                        className="divide-y overflow-hidden rounded-lg border bg-card"
                    >
                        {visible.map((unitOwner) => (
                            <UnitOwnerRow
                                key={unitOwner.id}
                                unitOwner={unitOwner}
                                today={today}
                                defaultOpen={owners.length === 1}
                                onAddUnit={() =>
                                    setOverlay({ kind: 'add-unit', unitOwner })
                                }
                                onEndUnit={(unit) =>
                                    setOverlay({ kind: 'end', unitOwner, unit })
                                }
                                onEditShare={(unit) =>
                                    setOverlay({
                                        kind: 'share',
                                        unitOwner,
                                        unit,
                                    })
                                }
                                menu={
                                    <DropdownMenu>
                                        <DropdownMenuTrigger
                                            render={
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Actions for ${unitOwner.name}`}
                                                />
                                            }
                                        >
                                            {resending === unitOwner.id ? (
                                                <Spinner />
                                            ) : (
                                                <MoreHorizontal />
                                            )}
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setOverlay({
                                                        kind: 'edit',
                                                        unitOwner,
                                                    })
                                                }
                                            >
                                                Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setOverlay({
                                                        kind: 'add-unit',
                                                        unitOwner,
                                                    })
                                                }
                                            >
                                                Add unit
                                            </DropdownMenuItem>
                                            {unitOwner.canCopyMessage && (
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        setOverlay({
                                                            kind: 'message',
                                                            unitOwner,
                                                        })
                                                    }
                                                >
                                                    Copy sign-in message
                                                </DropdownMenuItem>
                                            )}
                                            {unitOwner.canResend && (
                                                <DropdownMenuItem
                                                    disabled={
                                                        resending !== null
                                                    }
                                                    onClick={() =>
                                                        resendInvitation(
                                                            unitOwner,
                                                        )
                                                    }
                                                >
                                                    Resend invitation
                                                </DropdownMenuItem>
                                            )}
                                            {unitOwner.canReset && (
                                                <DropdownMenuItem
                                                    disabled={
                                                        resending !== null
                                                    }
                                                    onClick={() =>
                                                        resetPassword(unitOwner)
                                                    }
                                                >
                                                    Reset temp password
                                                </DropdownMenuItem>
                                            )}
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onClick={() =>
                                                    setOverlay({
                                                        kind: 'archive',
                                                        unitOwner,
                                                    })
                                                }
                                            >
                                                Archive
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                }
                            />
                        ))}
                        {visible.length === 0 && (
                            <li className="p-6 text-center text-sm text-muted-foreground">
                                No unit owner matches “{query}”.
                            </li>
                        )}
                    </ul>
                </>
            )}
            {overlay?.kind === 'edit' && (
                <UnitOwnerForm
                    unitOwner={overlay.unitOwner}
                    kinds={kinds}
                    genders={genders}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'add-unit' && (
                <AddUnitForm
                    unitOwner={overlay.unitOwner}
                    rooms={rooms}
                    today={today}
                    defaultShare={settings.defaultSharePercent}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'share' && (
                <EditOwnershipShareForm
                    unitOwner={overlay.unitOwner}
                    unit={overlay.unit}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'end' && (
                <EndOwnershipForm
                    unitOwner={overlay.unitOwner}
                    unit={overlay.unit}
                    today={today}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'archive' && (
                <ArchiveUnitOwnerDialog
                    unitOwner={overlay.unitOwner}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'message' && (
                <SignInMessageDialog
                    unitOwnerId={overlay.unitOwner.id}
                    onClose={close}
                />
            )}
        </div>
    );
}

UnitOwnersIndex.layout = {
    breadcrumbs: [
        { title: 'Settings', href: profile() },
        { title: 'Unit owners', href: index() },
    ],
};
