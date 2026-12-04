import { formatDate } from '@/components/pms/date-text';
import { Fragment } from 'react';
import { MoneyText } from '@/components/pms/money-text';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

export function StatementUnitCard({
    roomNumber,
    lines,
    currency,
}: {
    roomNumber: string;
    lines: App.Data.OwnerStatements.OwnerStatementOwnerLineData[];
    currency: App.Data.Property.CurrencyData;
}) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{roomNumber}</CardTitle>
                <CardDescription>{lines[0].roomTypeName}</CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col divide-y">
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
            </CardContent>
        </Card>
    );
}
