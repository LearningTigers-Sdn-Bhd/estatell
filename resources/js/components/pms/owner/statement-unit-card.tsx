import { useIsMobile } from '@/hooks/use-mobile';
import { ChevronDown } from 'lucide-react';
import { formatDate } from '@/components/pms/date-text';
import { Fragment } from 'react';
import { MoneyText } from '@/components/pms/money-text';

export function StatementUnitCard({
    roomNumber,
    lines,
    currency,
}: {
    roomNumber: string;
    lines: App.Data.OwnerStatements.OwnerStatementOwnerLineData[];
    currency: App.Data.Property.CurrencyData;
}) {
    const mobile = useIsMobile();
    const Wrapper = mobile ? 'details' : 'section';
    const Heading = mobile ? 'summary' : 'header';
    return (
        <Wrapper className="group border-t py-2 md:grid md:grid-cols-3 md:gap-3 md:py-5">
            <Heading className="flex min-h-11 items-center justify-between gap-2 max-md:cursor-pointer max-md:rounded-sm max-md:focus-visible:outline-ring md:items-start">
                <div>
                    <h4 className="font-heading text-base font-semibold">
                        Unit {roomNumber}
                    </h4>
                    <p className="text-sm text-muted-foreground">
                        {lines[0].roomTypeName}
                    </p>
                </div>
                {mobile && (
                    <span className="grid size-7 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground group-open:bg-secondary group-open:text-foreground">
                        <ChevronDown
                            aria-hidden
                            className="size-4 group-open:rotate-180 motion-safe:transition-transform"
                        />
                    </span>
                )}
            </Heading>
            <div className="flex min-w-0 flex-col divide-y text-sm max-md:mt-3 sm:col-span-2">
                {lines.map((line) => (
                    <div
                        key={line.ownedFrom}
                        className="flex flex-col gap-3 py-3 first:pt-0 last:pb-0"
                    >
                        <p className="text-sm text-muted-foreground tabular-nums">
                            <time dateTime={line.ownedFrom}>
                                {formatDate(line.ownedFrom)}
                            </time>
                            {' – '}
                            <time dateTime={line.ownedTo}>
                                {formatDate(line.ownedTo)}
                            </time>
                            {' · '}
                            {line.nights}{' '}
                            {line.nights === 1 ? 'night' : 'nights'} booked
                        </p>
                        {line.bookings && line.bookings.length > 0 && (
                            <ul className="flex flex-col gap-1 rounded-md bg-muted/50 p-3 text-sm tabular-nums">
                                {line.bookings.map((booking, index) => (
                                    <li
                                        key={`${booking.arrival}-${index}`}
                                        className="flex items-center justify-between gap-3"
                                    >
                                        <span className="text-muted-foreground">
                                            {formatDate(booking.arrival)}
                                            {' – '}
                                            {formatDate(booking.departure)}
                                            {' · '}
                                            {booking.guests}{' '}
                                            {booking.guests === 1
                                                ? 'guest'
                                                : 'guests'}
                                        </span>
                                        <MoneyText
                                            amount={booking.amount}
                                            currency={currency}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
                            <dt>Revenue</dt>
                            <dd className="text-right">
                                <MoneyText
                                    amount={line.revenue}
                                    currency={currency}
                                />
                            </dd>
                            <dt>Costs</dt>
                            <dd className="text-right">
                                <MoneyText
                                    amount={line.costsTotal}
                                    currency={currency}
                                />
                            </dd>
                            {line.costs.map((cost, index) => (
                                <Fragment key={`${cost.name}-${index}`}>
                                    <dt className="pl-3 break-words text-muted-foreground">
                                        {cost.name}
                                    </dt>
                                    <dd className="text-right text-muted-foreground">
                                        <MoneyText
                                            amount={cost.amount}
                                            currency={currency}
                                        />
                                    </dd>
                                </Fragment>
                            ))}
                            <dt>Revenue after costs</dt>
                            <dd className="text-right">
                                <MoneyText
                                    amount={line.net}
                                    currency={currency}
                                />
                            </dd>
                            <dt className="font-medium">
                                {line.ownerAmount.startsWith('-')
                                    ? 'Due from you'
                                    : 'Your amount'}
                            </dt>
                            <dd className="text-right font-medium">
                                <MoneyText
                                    amount={line.ownerAmount.replace(/^-/, '')}
                                    currency={currency}
                                />
                            </dd>
                        </dl>
                        <p className="text-sm text-muted-foreground">
                            Your share:{' '}
                            {line.sharePercent
                                .replace(/(\.\d*?)0+$/, '$1')
                                .replace(/\.$/, '')}
                            % of revenue after costs.
                        </p>
                    </div>
                ))}
            </div>
        </Wrapper>
    );
}
