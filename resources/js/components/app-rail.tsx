import { Link, usePage } from '@inertiajs/react';
import { Network } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { AreaFlyout } from '@/components/area-flyout';
import type { FlyoutArea } from '@/components/area-flyout';
import { RailBusinessDate } from '@/components/business-date-indicator';
import { navIcon } from '@/lib/navigation';
import { onePageHref, railItemState } from '@/lib/rail';
import type { RailItemState } from '@/lib/rail';
import { dashboard } from '@/routes';
import { dashboard as groupDashboard } from '@/routes/group';

const railItemClass =
    'flex w-full flex-col items-center gap-1 rounded-md px-1 py-2 text-center text-xs leading-tight font-medium outline-hidden transition-colors hover:bg-rail-accent focus-visible:ring-2 focus-visible:ring-rail-foreground data-[state=current]:bg-rail-accent data-[state=open]:bg-rail-accent';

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
                <span>{label}</span>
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
            <span>{label}</span>
        </button>
    );
}

/**
 * The full-height staff rail in the property's primary colour: the Estatell logo, one item per area from
 * `App\Navigation\StaffNavigation`, then All properties (group users only) and the business date. An area with one
 * page links straight to it; any other area opens its menu in the `AreaFlyout`. The current area is one step darker.
 * See docs/design-system/09-app-shell.md.
 */
export function AppRail() {
    const { navigation, groupSwitcher } = usePage().props;
    const railRef = useRef<HTMLElement>(null);
    const [openKey, setOpenKey] = useState<string | null>(null);

    if (!navigation) {
        return null;
    }

    const activeKey = navigation.active ?? navigation.contexts[0]?.key;
    const allProperties: FlyoutArea = {
        key: 'all-properties',
        label: 'All properties',
        groups: [
            {
                label: 'Groups',
                items: groupSwitcher.map((group) => ({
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
    const areas: FlyoutArea[] = [...navigation.contexts, allProperties];
    const openArea = areas.find((area) => area.key === openKey) ?? null;
    const toggle = (key: string) =>
        setOpenKey((current) => (current === key ? null : key));
    const stateOf = (key: string) => railItemState(key, openKey, activeKey);

    return (
        <>
            <nav
                ref={railRef}
                aria-label="Areas"
                className="flex h-full w-(--rail-width) shrink-0 flex-col bg-rail text-rail-foreground"
            >
                <Link
                    href={dashboard()}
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
                <ul className="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto overscroll-none p-1.5">
                    {navigation.contexts.map((context) => {
                        const Icon = navIcon(context.icon);
                        const href = onePageHref(context);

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
                                    href={href ?? undefined}
                                    onClick={
                                        href
                                            ? () => setOpenKey(null)
                                            : () => toggle(context.key)
                                    }
                                />
                            </li>
                        );
                    })}
                </ul>
                <div className="flex shrink-0 flex-col gap-1 p-1.5">
                    {groupSwitcher.length === 1 && (
                        <RailItem
                            label="All properties"
                            icon={<Network aria-hidden className="size-5" />}
                            state="idle"
                            href={groupDashboard.url({
                                propertyGroup: groupSwitcher[0].id,
                            })}
                            onClick={() => setOpenKey(null)}
                        />
                    )}
                    {groupSwitcher.length > 1 && (
                        <RailItem
                            label="All properties"
                            icon={<Network aria-hidden className="size-5" />}
                            state={stateOf(allProperties.key)}
                            onClick={() => toggle(allProperties.key)}
                        />
                    )}
                    <RailBusinessDate />
                </div>
            </nav>
            <AreaFlyout
                area={openArea}
                railRef={railRef}
                onClose={() => setOpenKey(null)}
            />
        </>
    );
}
