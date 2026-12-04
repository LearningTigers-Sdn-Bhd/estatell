import { Head, router } from '@inertiajs/react';
import { MoreHorizontal, Plus, Users } from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/pms/empty-state';
import type { EnumOption } from '@/components/pms/enum-select';
import { PageHeader } from '@/components/pms/page-header';
import {
    AddUnitForm,
    EditOwnershipShareForm,
    EndOwnershipForm,
} from '@/components/pms/unit-owners/ownership-forms';
import {
    ArchiveUnitOwnerDialog,
    SignInMessageDialog,
} from '@/components/pms/unit-owners/unit-owner-dialogs';
import { UnitOwnerForm } from '@/components/pms/unit-owners/unit-owner-form';
import { BankDialog } from '@/components/pms/unit-owners/bank-dialog';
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
import { reset, resend } from '@/routes/settings/unit-owners/login';

import { TabLinks } from '@/components/pms/tab-links';
import {
    ownerTabs,
    ownerBreadcrumbs,
} from '@/components/pms/unit-owners/owner-tabs';

type UnitOwner = App.Data.UnitOwners.UnitOwnerRowData;
type Unit = App.Data.UnitOwners.UnitOwnerUnitData;
type Overlay =
    | { kind: 'edit'; unitOwner: UnitOwner | null }
    | {
          kind: 'add-unit' | 'archive' | 'message' | 'bank';
          unitOwner: UnitOwner;
      }
    | { kind: 'end' | 'share'; unitOwner: UnitOwner; unit: Unit };

export default function UnitOwnersIndex({
    owners,
    rooms,
    kinds,
    genders,
    defaultShare,
    today,
}: {
    owners: UnitOwner[];
    rooms: App.Data.UnitOwners.UnitOwnerRoomOptionData[];
    kinds: EnumOption[];
    genders: EnumOption[];
    defaultShare: string;
    today: string;
}) {
    const [overlay, setOverlay] = useState<Overlay | null>(null);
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
                description="Manage unit ownership, portal access and statement settings."
            />
            <TabLinks
                tabs={ownerTabs()}
                activeTab="owners"
                panelWidth="full"
                panelClassName="grid gap-3"
            >
                {owners.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="No unit owners yet"
                        description="Add the people who own the units you run."
                        action={add}
                    />
                ) : (
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <h2 className="text-base font-semibold">
                                Owner directory
                            </h2>
                            {add}
                        </div>
                        {owners.length > 6 && (
                            <Input
                                type="search"
                                aria-label="Search unit owners"
                                placeholder="Search owner or unit"
                                value={query}
                                onChange={(event) =>
                                    setQuery(event.target.value)
                                }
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
                                        setOverlay({
                                            kind: 'add-unit',
                                            unitOwner,
                                        })
                                    }
                                    onEndUnit={(unit) =>
                                        setOverlay({
                                            kind: 'end',
                                            unitOwner,
                                            unit,
                                        })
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
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        setOverlay({
                                                            kind: 'bank',
                                                            unitOwner,
                                                        })
                                                    }
                                                >
                                                    Bank details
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
                                                            resetPassword(
                                                                unitOwner,
                                                            )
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
            </TabLinks>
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
                    defaultShare={defaultShare}
                    onClose={close}
                />
            )}
            {overlay?.kind === 'bank' && (
                <BankDialog unitOwner={overlay.unitOwner} onClose={close} />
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
    breadcrumbs: ownerBreadcrumbs('owners'),
};
