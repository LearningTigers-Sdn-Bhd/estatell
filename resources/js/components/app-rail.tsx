import { Link, router, usePage } from '@inertiajs/react';
import { Network } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AreaFlyout } from '@/components/area-flyout';
import type { FlyoutArea } from '@/components/area-flyout';
import { RailBusinessDate } from '@/components/business-date-indicator';
import { NightAuditSheet } from '@/components/pms/night-audit/night-audit-sheet';
import { navIcon } from '@/lib/navigation';
import { nightAuditItem, railItemState } from '@/lib/rail';
import { cn } from '@/lib/utils';
import type { RailItemState } from '@/lib/rail';
import { dashboard } from '@/routes';
import { dashboard as groupDashboard } from '@/routes/group';

const railItemClass =
    'flex w-full flex-col items-center gap-1 rounded-md px-0.5 py-2 text-center text-xs leading-tight font-medium outline-hidden transition-colors hover:bg-rail-accent focus-visible:ring-2 focus-visible:ring-rail-foreground data-[state=current]:bg-rail-accent data-[state=open]:bg-rail-accent';

function RailItem({
    label,
    icon,
    state,
    href,
    onClick,
}: {
    label: string;
    icon: ReactNode;
    state: RailItemState;
    href?: string;
    onClick?: () => void;
}) {
    if (href) {
        return (
            <Link
                href={href}
                prefetch
                className={railItemClass}
                data-state={state}
                aria-current={state === 'current' ? 'page' : undefined}
                onClick={onClick}
            >
                {icon}
                <span className="max-w-full truncate">{label}</span>
            </Link>
        );
    }

    return (
        <button
            type="button"
            className={railItemClass}
            data-state={state}
            aria-expanded={state === 'open'}
            aria-haspopup="dialog"
            onClick={onClick}
        >
            {icon}
            <span className="max-w-full truncate">{label}</span>
        </button>
    );
}

/**
 * The All properties menu for group users: one link per property group the user may open.
 */
export function allPropertiesArea(
    groups: { id: number; name: string }[],
): FlyoutArea {
    return {
        key: 'all-properties',
        label: 'All properties',
        icon: 'network',
        groups: [
            {
                label: 'Groups',
                items: groups.map((group) => ({
                    title: group.name,
                    href: groupDashboard.url({ propertyGroup: group.id }),
                    icon: 'network',
                    external: false,
                    active: false,
                    action: null,
                    badge: null,
                })),
            },
        ],
    };
}

/**
 * The full-height staff rail in the property's primary colour: the Estatell logo, one item per area from
 * `App\Navigation\StaffNavigation` (or `GroupNavigation` in group mode, where Properties stays marked and the logo opens
 * the group dashboard), then All properties (group users only), Run Night Audit (when the user may run it)
 * and the business date. Each area opens its
 * menu in the `AreaFlyout`. The current area is one step darker.
 * See docs/design-system/09-app-shell.md.
 */
export function AppRail() {
    const { navigation, groupSwitcher, propertyGroup } = usePage().props;
    const railRef = useRef<HTMLElement>(null);
    const [openKey, setOpenKey] = useState<string | null>(null);
    // True from the end of the flyout's open transition to the end of its close transition.
    const [flyoutShown, setFlyoutShown] = useState(false);
    // The area of a page the user picked, marked until that visit ends, so the old page's area does not light up again.
    const [pendingKey, setPendingKey] = useState<string | null>(null);
    const [auditOpen, setAuditOpen] = useState(false);

    useEffect(() => {
        const clear = () => setPendingKey(null);
        const removeFinish = router.on('finish', clear);
        const removeNavigate = router.on('navigate', clear);

        return () => {
            removeFinish();
            removeNavigate();
        };
    }, []);

    if (!navigation) {
        return null;
    }

    const activeKey = navigation.active ?? navigation.contexts[0]?.key;
    const allProperties = allPropertiesArea(groupSwitcher);
    const nightAudit = nightAuditItem(navigation.contexts);
    const NightAuditIcon = nightAudit ? navIcon(nightAudit.icon) : undefined;
    const areas: FlyoutArea[] = [...navigation.contexts, allProperties];
    const openArea = areas.find((area) => area.key === openKey) ?? null;
    const toggle = (key: string) =>
        setOpenKey((current) => (current === key ? null : key));
    const stateOf = (key: string) =>
        railItemState(key, openKey, pendingKey ?? activeKey);
    // In group mode Properties stays marked as well as the area, since every page there covers all the properties.
    const propertiesState = (key: string): RailItemState =>
        railItemState(key, openKey, propertyGroup ? key : null);
    // The flyout slides in from under the rail, so the rail stays above it while the flyout opens, shows or closes.
    // Only then: at other times dialogs must cover the rail.
    const raised = openKey !== null || flyoutShown;

    return (
        <>
            <nav
                ref={railRef}
                aria-label="Areas"
                className={cn(
                    'relative flex h-full w-(--rail-width) shrink-0 flex-col bg-rail text-rail-foreground',
                    raised && 'z-60',
                )}
            >
                <Link
                    href={
                        propertyGroup
                            ? groupDashboard({
                                  propertyGroup: propertyGroup.id,
                              })
                            : dashboard()
                    }
                    aria-label="Dashboard"
                    className="flex h-14 shrink-0 items-center justify-center outline-hidden focus-visible:ring-2 focus-visible:ring-rail-foreground"
                    onClick={() => setOpenKey(null)}
                >
                    <img
                        src="/icon.png"
                        alt=""
                        width={32}
                        height={32}
                        className="size-8 rounded-md"
                    />
                </Link>
                <ul className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto overscroll-none p-1">
                    {navigation.contexts.map((context) => {
                        const Icon = navIcon(context.icon);

                        return (
                            <li key={context.key}>
                                <RailItem
                                    label={context.label}
                                    icon={
                                        Icon && (
                                            <Icon
                                                aria-hidden
                                                className="size-5"
                                            />
                                        )
                                    }
                                    state={stateOf(context.key)}
                                    onClick={() => toggle(context.key)}
                                />
                            </li>
                        );
                    })}
                </ul>
                <div className="flex shrink-0 flex-col gap-1 p-1">
                    {groupSwitcher.length === 1 && (
                        <RailItem
                            label="Properties"
                            icon={<Network aria-hidden className="size-5" />}
                            state={propertiesState(allProperties.key)}
                            href={groupDashboard.url({
                                propertyGroup: groupSwitcher[0].id,
                            })}
                            onClick={() => setOpenKey(null)}
                        />
                    )}
                    {groupSwitcher.length > 1 && (
                        <RailItem
                            label="Properties"
                            icon={<Network aria-hidden className="size-5" />}
                            state={propertiesState(allProperties.key)}
                            onClick={() => toggle(allProperties.key)}
                        />
                    )}
                    {nightAudit && (
                        <RailItem
                            label="Night audit"
                            icon={
                                NightAuditIcon && (
                                    <NightAuditIcon
                                        aria-hidden
                                        className="size-5"
                                    />
                                )
                            }
                            state="idle"
                            onClick={() => {
                                setOpenKey(null);
                                setAuditOpen(true);
                            }}
                        />
                    )}
                    <RailBusinessDate />
                </div>
            </nav>
            <AreaFlyout
                area={openArea}
                railRef={railRef}
                onClose={() => setOpenKey(null)}
                onVisit={() => setPendingKey(openKey)}
                onOpenChangeComplete={setFlyoutShown}
                onNightAudit={() => setAuditOpen(true)}
            />
            <NightAuditSheet open={auditOpen} onOpenChange={setAuditOpen} />
        </>
    );
}
