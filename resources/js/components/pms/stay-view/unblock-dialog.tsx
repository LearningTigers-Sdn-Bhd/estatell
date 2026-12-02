import { router, useForm } from '@inertiajs/react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Field,
    FieldContent,
    FieldDescription,
    FieldError,
    FieldLabel,
    FieldLegend,
    FieldSet,
} from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Spinner } from '@/components/ui/spinner';
import {
    bulkCancel,
    bulkEnd,
    destroy,
    end,
    update,
} from '@/routes/front-desk/room-blocks';
import { dayLabel, nightCount, placeLabel } from './stay-places';
import { bulkUnblockPlan, unblockPlan } from './unblock-plan';
import type { NightSpan } from './unblock-plan';

type Block = App.Data.StayView.BlockData;
type Room = App.Data.StayView.RoomRowData;

/** What staff picked to unblock: some nights of one block, or several whole blocks. */
export type UnblockRequest =
    | { kind: 'one'; block: Block; nights: NightSpan }
    | { kind: 'many'; blocks: Block[] };

const ROOM_STATUSES = [
    { value: 'dirty', label: 'Dirty', description: 'Needs cleaning first.' },
    {
        value: 'clean',
        label: 'Clean',
        description: 'Ready for the next guest.',
    },
];

/** "Room 203", or "Bed 2 · D1" for a bed block. */
export function blockUnitName(block: Block, rooms: Room[]): string {
    const bed =
        block.bedId === null
            ? undefined
            : rooms.find((room) => room.bedId === block.bedId);

    if (bed) {
        return placeLabel(bed);
    }

    const room = rooms.find((row) => row.roomId === block.roomId);

    return `Room ${room?.roomNumber ?? block.roomId}`;
}

function rangeText({ firstNight, lastNight }: NightSpan): string {
    const nights = nightCount(firstNight, lastNight) + 1;
    const days =
        firstNight === lastNight
            ? dayLabel(firstNight)
            : `${dayLabel(firstNight)} – ${dayLabel(lastNight)}`;

    return `${days} (${nights} ${nights === 1 ? 'night' : 'nights'})`;
}

/**
 * The confirm Dialog of an Unblock on the Timeline. One block: it names the block, the nights to unblock and what is
 * left, then cancels, ends or moves a date of the block. Several blocks: it lists them and ends the begun ones and
 * cancels the rest, as the Room blocks page's bulk actions do. Ending a whole room asks Clean or Dirty. Nothing saves
 * until **Unblock**. Each route redirects back with a toast, which reloads the grid.
 */
export function UnblockDialog({
    request,
    rooms,
    today,
    onClose,
}: {
    request: UnblockRequest | null;
    rooms: Room[];
    today: string;
    onClose: () => void;
}) {
    const form = useForm<{ room_status: string }>({ room_status: 'dirty' });
    const plan =
        request?.kind === 'one'
            ? unblockPlan(request.block, request.nights, today)
            : null;
    const bulk =
        request?.kind === 'many'
            ? bulkUnblockPlan(request.blocks, today)
            : null;
    const ending =
        request?.kind === 'one'
            ? plan?.kind === 'end'
                ? [request.block]
                : []
            : (bulk?.end ?? []);
    const asksStatus = ending.some((block) => block.bedId === null);
    const destructive =
        plan?.kind === 'cancel' || plan?.kind === 'end' || bulk !== null;

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };
    const options = { preserveScroll: true, onSuccess: close };

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (request?.kind === 'many' && bulk) {
            const cancelRest = () =>
                bulk.cancel.length > 0
                    ? router.post(
                          bulkCancel.url(),
                          { block_ids: bulk.cancel.map((block) => block.id) },
                          options,
                      )
                    : close();

            if (bulk.end.length === 0) {
                cancelRest();

                return;
            }

            form.transform((data) => ({
                ...data,
                block_ids: bulk.end.map((block) => block.id),
            }));
            form.post(bulkEnd.url(), {
                preserveScroll: true,
                onSuccess: cancelRest,
            });

            return;
        }

        if (request?.kind !== 'one' || plan === null) {
            return;
        }

        const roomBlock = request.block.id;

        form.transform((data) => data);

        if (plan.kind === 'cancel') {
            form.delete(destroy.url({ roomBlock }), options);
        } else if (plan.kind === 'end') {
            form.post(end.url({ roomBlock }), options);
        } else if (plan.kind === 'end-earlier' || plan.kind === 'start-later') {
            form.transform(() => ({
                reason: request.block.reason,
                notes: request.block.notes ?? '',
                starts_on:
                    plan.kind === 'start-later'
                        ? plan.startsOn
                        : request.block.firstNight,
                ends_on:
                    plan.kind === 'end-earlier'
                        ? plan.endsOn
                        : request.block.lastNight,
            }));
            form.put(update.url({ roomBlock }), options);
        }
    };

    const title =
        request?.kind === 'many'
            ? `Unblock ${request.blocks.length} blocks?`
            : request
              ? `Unblock ${blockUnitName(request.block, rooms)}?`
              : '';

    return (
        <AlertDialog
            open={request !== null}
            onOpenChange={(open) => !open && close()}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>{title}</AlertDialogTitle>
                    <AlertDialogDescription>
                        {request?.kind === 'one' && plan
                            ? describeOne(request.block, request.nights, plan)
                            : 'Each block is unblocked whole, from today. A block that has started ends today; one that has not is deleted.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    {request?.kind === 'many' && bulk && (
                        <ul className="flex flex-col gap-1 text-sm">
                            {request.blocks.map((block) => (
                                <li
                                    key={block.id}
                                    className="flex justify-between gap-4"
                                >
                                    <span>
                                        {blockUnitName(block, rooms)} ·{' '}
                                        {block.reasonLabel}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {bulk.end.includes(block)
                                            ? 'Ends today'
                                            : 'Deleted'}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                    {asksStatus && (
                        <FieldSet>
                            <FieldLegend variant="label">
                                {ending.filter((block) => block.bedId === null)
                                    .length === 1
                                    ? 'Room is'
                                    : 'Rooms are'}
                            </FieldLegend>
                            <RadioGroup
                                value={form.data.room_status}
                                onValueChange={(value) =>
                                    form.setData('room_status', String(value))
                                }
                            >
                                {ROOM_STATUSES.map((option) => (
                                    <FieldLabel
                                        key={option.value}
                                        htmlFor={`unblock-status-${option.value}`}
                                    >
                                        <Field orientation="horizontal">
                                            <RadioGroupItem
                                                id={`unblock-status-${option.value}`}
                                                value={option.value}
                                            />
                                            <FieldContent>
                                                <span className="text-sm font-medium">
                                                    {option.label}
                                                </span>
                                                <FieldDescription>
                                                    {option.description}
                                                </FieldDescription>
                                            </FieldContent>
                                        </Field>
                                    </FieldLabel>
                                ))}
                            </RadioGroup>
                            <FieldError>{form.errors.room_status}</FieldError>
                        </FieldSet>
                    )}
                    <AlertDialogFooter>
                        <AlertDialogCancel>Keep blocked</AlertDialogCancel>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={form.processing}
                            focusableWhenDisabled
                        >
                            {form.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            {request?.kind === 'many'
                                ? `Unblock ${request.blocks.length}`
                                : 'Unblock'}
                        </Button>
                    </AlertDialogFooter>
                </form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

/** The block, the nights to unblock and what is left, as one description. */
function describeOne(
    block: Block,
    nights: NightSpan,
    plan: ReturnType<typeof unblockPlan>,
): string {
    const whole = `${block.reasonLabel} · ${rangeText(block)}.`;
    const picked = `Unblock ${rangeText(nights)}.`;

    switch (plan.kind) {
        case 'cancel':
            return `${whole} ${picked} The block has not started, so it is deleted and the nights go back on sale.`;
        case 'end':
            return `${whole} ${picked} The block ends today and goes back on sale from tonight.`;
        case 'end-earlier':
            return `${whole} ${picked} Left: ${rangeText({ firstNight: block.firstNight, lastNight: plan.endsOn })}. The block will end on ${dayLabel(plan.endsOn)}.`;
        case 'start-later':
            return `${whole} ${picked} Left: ${rangeText({ firstNight: plan.startsOn, lastNight: block.lastNight })}. The block will start on ${dayLabel(plan.startsOn)}.`;
        default:
            return whole;
    }
}
