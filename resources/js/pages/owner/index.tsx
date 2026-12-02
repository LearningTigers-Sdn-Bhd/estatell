import { Head, Link } from '@inertiajs/react';
import { Building2, ChevronRight } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { OwnerInvitation } from '@/components/pms/owner/owner-invitation';
import { OwnerPropertyLogo } from '@/components/pms/owner/owner-property-logo';
import { PageHeader } from '@/components/pms/page-header';
import { index, show } from '@/routes/owner';

export default function OwnerIndex({
    invitations,
    properties,
}: {
    invitations: App.Data.UnitOwners.OwnerInvitationData[];
    properties: App.Data.UnitOwners.OwnerPropertyData[];
}) {
    return (
        <div className="flex flex-1 flex-col gap-6 p-4">
            <Head title="Unit owner dashboard" />
            <PageHeader
                title="Dashboard"
                description="The properties that gave you a unit owner login."
            />

            {invitations.length > 0 && (
                <section className="flex flex-col gap-2">
                    <h2 className="text-sm font-medium">Invitations</h2>
                    <ul className="flex flex-col gap-2">
                        {invitations.map((invitation) => (
                            <OwnerInvitation
                                key={invitation.linkId}
                                invitation={invitation}
                            />
                        ))}
                    </ul>
                </section>
            )}

            <section className="flex flex-col gap-2">
                <h2 className="text-sm font-medium">Properties</h2>
                {properties.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title="No linked properties"
                        description="Your properties appear here once your access is active."
                    />
                ) : (
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {properties.map((property) => (
                            <li key={property.code}>
                                <Link
                                    href={show(property.code)}
                                    aria-label={`Open ${property.name}`}
                                    className="group flex items-center gap-3 rounded-lg border bg-card p-3 transition-colors hover:bg-accent"
                                >
                                    <OwnerPropertyLogo {...property} />
                                    <span className="flex min-w-0 flex-1 flex-col">
                                        <span className="truncate font-medium">
                                            {property.name}
                                        </span>
                                        <span className="truncate text-xs text-muted-foreground tabular-nums">
                                            {property.unitCount}{' '}
                                            {property.unitCount === 1
                                                ? 'unit'
                                                : 'units'}{' '}
                                            · {property.nightsBookedThisMonth}{' '}
                                            nights booked this month
                                        </span>
                                    </span>
                                    <ChevronRight
                                        aria-hidden
                                        className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5"
                                    />
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

OwnerIndex.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: index() }],
};
