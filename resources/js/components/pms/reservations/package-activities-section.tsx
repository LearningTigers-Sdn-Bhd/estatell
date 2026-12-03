import { DatePicker } from '@/components/pms/date-picker';
import { EnumSelect } from '@/components/pms/enum-select';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { ActivityChoice, ActivityRow } from './package-activities';

/**
 * The Activities tab of the booking form: the activities the booked packages suggest, ticked or not as the package
 * says. Staff tick or untick each one and change its day, session and places. Ticked rows are booked In package when
 * the booking saves; a full session refuses the save with an error on its row. The server checks every rule.
 */
export function PackageActivitiesSection({
    rows,
    arrival,
    departure,
    errors,
    onChange,
}: {
    rows: ActivityRow[];
    arrival: string;
    departure: string;
    errors: Record<string, string | undefined>;
    onChange: (optionId: number, choice: ActivityChoice) => void;
}) {
    let sent = -1;

    const change = (row: ActivityRow, values: Partial<ActivityChoice>) => {
        const { option: _option, ...choice } = row;

        onChange(row.option.id, { ...choice, ...values });
    };

    return (
        <div className="flex flex-col gap-3">
            <p className="text-sm text-muted-foreground">
                The package suggests these activities. Ticked ones are booked In
                package, with no charge, and show on the Activities run sheet.
            </p>
            <div className="overflow-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-10">
                                <span className="sr-only">Book</span>
                            </TableHead>
                            <TableHead>Activity</TableHead>
                            <TableHead>Date</TableHead>
                            <TableHead>Time</TableHead>
                            <TableHead>Places</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((row) => {
                            if (row.ticked) {
                                sent += 1;
                            }

                            const error = row.ticked
                                ? errors[`activities.${sent}`]
                                : undefined;
                            const sessions = row.option.sessions.map(
                                (session) => ({
                                    value: String(session.id),
                                    label: `${session.startsAt}–${session.endsAt}`,
                                }),
                            );

                            return (
                                <TableRow
                                    key={row.option.id}
                                    className={
                                        row.ticked
                                            ? undefined
                                            : 'text-muted-foreground'
                                    }
                                >
                                    <TableCell className="align-top">
                                        <Checkbox
                                            aria-label={`Book ${row.option.facilityName}`}
                                            className="mt-2"
                                            checked={row.ticked}
                                            onCheckedChange={(checked) =>
                                                change(row, {
                                                    ticked: checked === true,
                                                })
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <div className="flex items-center gap-2 pt-1.5">
                                            <span className="font-medium">
                                                {row.option.facilityName}
                                            </span>
                                            <Badge variant="secondary">
                                                In package
                                            </Badge>
                                        </div>
                                        <FieldError>{error}</FieldError>
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <DatePicker
                                            className="w-40"
                                            value={row.booking_date}
                                            min={arrival}
                                            max={departure || undefined}
                                            onChange={(value) =>
                                                change(row, {
                                                    booking_date: value,
                                                })
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="align-top">
                                        {sessions.length > 0 ? (
                                            <EnumSelect
                                                aria-label={`${row.option.facilityName} session`}
                                                className="w-36"
                                                options={sessions}
                                                value={row.session_id}
                                                disabled={!row.ticked}
                                                onValueChange={(value) => {
                                                    const session =
                                                        row.option.sessions.find(
                                                            (item) =>
                                                                String(
                                                                    item.id,
                                                                ) === value,
                                                        );

                                                    change(row, {
                                                        session_id: value,
                                                        starts_at:
                                                            session?.startsAt ??
                                                            '',
                                                        ends_at:
                                                            session?.endsAt ??
                                                            '',
                                                    });
                                                }}
                                            />
                                        ) : (
                                            <div className="flex items-center gap-1">
                                                <Input
                                                    type="time"
                                                    aria-label={`${row.option.facilityName} start`}
                                                    className="w-28"
                                                    value={row.starts_at}
                                                    disabled={!row.ticked}
                                                    onChange={(event) =>
                                                        change(row, {
                                                            starts_at:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                                <span aria-hidden>–</span>
                                                <Input
                                                    type="time"
                                                    aria-label={`${row.option.facilityName} end`}
                                                    className="w-28"
                                                    value={row.ends_at}
                                                    disabled={!row.ticked}
                                                    onChange={(event) =>
                                                        change(row, {
                                                            ends_at:
                                                                event.target
                                                                    .value,
                                                        })
                                                    }
                                                />
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="align-top">
                                        <Input
                                            type="number"
                                            min="1"
                                            max="999"
                                            inputMode="numeric"
                                            aria-label={`${row.option.facilityName} places`}
                                            className="w-20"
                                            value={row.quantity}
                                            disabled={!row.ticked}
                                            onChange={(event) =>
                                                change(row, {
                                                    quantity:
                                                        event.target.value,
                                                })
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}
