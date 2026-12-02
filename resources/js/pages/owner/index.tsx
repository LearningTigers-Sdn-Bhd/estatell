import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Building2, Mail } from 'lucide-react';
import { EmptyState } from '@/components/pms/empty-state';
import { OwnerInvitation } from '@/components/pms/owner/owner-invitation';
import { OwnerPropertyLogo } from '@/components/pms/owner/owner-property-logo';
import { PageHeader } from '@/components/pms/page-header';
import { buttonVariants } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import OwnerLayout from '@/layouts/owner-layout';
import { show } from '@/routes/owner';

export default function OwnerIndex({
    invitations,
    properties,
}: {
    invitations: App.Data.UnitOwners.OwnerInvitationData[];
    properties: App.Data.UnitOwners.OwnerPropertyData[];
}) {
    return (
        <div className="flex flex-col gap-6">
            <Head title="Unit owner dashboard" />
            <PageHeader title="Dashboard" />

            <Card>
                <CardHeader>
                    <CardTitle>Invitations</CardTitle>
                </CardHeader>
                <CardContent>
                    {invitations.length === 0 ? (
                        <EmptyState
                            icon={Mail}
                            title="No pending invitations"
                            description="Invitations appear here when a property invites you to its unit owner portal."
                        />
                    ) : (
                        <ul className="flex flex-col gap-3">
                            {invitations.map((invitation) => (
                                <OwnerInvitation
                                    key={invitation.linkId}
                                    invitation={invitation}
                                />
                            ))}
                        </ul>
                    )}
                </CardContent>
            </Card>

            <section className="flex flex-col gap-3">
                <h2 className="font-heading text-lg font-semibold">
                    Linked properties
                </h2>
                {properties.length === 0 ? (
                    <EmptyState
                        icon={Building2}
                        title="No linked properties"
                        description="Your properties appear here once your access is active."
                    />
                ) : (
                    <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {properties.map((property) => (
                            <li key={property.code}>
                                <Card className="h-full">
                                    <CardHeader>
                                        <CardTitle className="flex items-center gap-2">
                                            <OwnerPropertyLogo {...property} />
                                            {property.name}
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="flex flex-col items-start gap-3">
                                        <dl className="flex flex-col gap-1 text-sm tabular-nums">
                                            <div className="flex items-baseline gap-2">
                                                <dt className="text-muted-foreground">
                                                    Current units
                                                </dt>
                                                <dd>{property.unitCount}</dd>
                                            </div>
                                            <div className="flex items-baseline gap-2">
                                                <dt className="text-muted-foreground">
                                                    Nights booked this month
                                                </dt>
                                                <dd>
                                                    {
                                                        property.nightsBookedThisMonth
                                                    }
                                                </dd>
                                            </div>
                                        </dl>
                                        <Link
                                            href={show(property.code)}
                                            className={buttonVariants({
                                                variant: 'outline',
                                                size: 'sm',
                                            })}
                                            aria-label={`Open ${property.name}`}
                                        >
                                            Open dashboard
                                            <ArrowRight data-icon="inline-end" />
                                        </Link>
                                    </CardContent>
                                </Card>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}

OwnerIndex.layout = OwnerLayout;
