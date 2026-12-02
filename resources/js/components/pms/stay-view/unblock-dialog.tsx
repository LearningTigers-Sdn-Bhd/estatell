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
import { Badge } from '@/components/ui/badge';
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
import { placeLabel } from './stay-places';
import {
    bulkUnblockPlan,
    nightsIn,
    nightsLeft,
    nightsRange,
    unblockPlan,
} from './unblock-plan';
import type { NightSpan, UnblockPlan } from './unblock-plan';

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

/**
 * The confirm Dialog of an Unblock on the Timeline. One block: a line says what happens, and rows show the block, its
 * nights before → after and the nights to unblock, as the dates Dialog of a stay does; the button names the action
 * (Shorten, End or Delete block). Several blocks: it lists them and ends the begun ones and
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
    const roomEnding = ending.some((block) => block.bedId === null);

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
                            ? outcome(plan, request.block, roomEnding)
                            : 'Each block is unblocked whole, from today.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <form onSubmit={submit} className="flex flex-col gap-4">
                    {request?.kind === 'one' && plan && (
                        <OneBlockRows
                            block={request.block}
                            nights={request.nights}
                            plan={plan}
                            today={today}
                        />
                    )}
                    {request?.kind === 'many' && bulk && (
                        <ul className="flex flex-col gap-2 rounded-lg border p-3 text-sm">
                            {request.blocks.map((block) => (
                                <li
                                    key={block.id}
                                    className="grid grid-cols-[auto_1fr_auto_auto] items-center gap-3"
                                >
                                    <span className="font-medium">
                                        {blockUnitName(block, rooms)}
                                    </span>
                                    <span className="truncate text-muted-foreground">
                                        {block.reasonLabel}
                                    </span>
                                    <span className="tabular-nums">
                                        {nightsRange(block)}
                                    </span>
                                    <Badge variant="outline">
                                        {bulk.end.includes(block)
                                            ? 'Ends today'
                                            : 'Deleted'}
                                    </Badge>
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
                                ? `Unblock ${request.blocks.length} blocks`
                                : plan
                                  ? ACTION_LABELS[plan.kind]
                                  : 'Unblock'}
                        </Button>
                    </AlertDialogFooter>
                </form>
            </AlertDialogContent>
        </AlertDialog>
    );
}

/** The button of a one-block Unblock: it names what saving does. */
const ACTION_LABELS: Record<UnblockPlan['kind'], string> = {
    cancel: 'Delete block',
    end: 'End block',
    'end-earlier': 'Shorten block',
    'start-later': 'Shorten block',
    middle: 'Unblock',
};

function formatDay(date: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(`${date}T00:00:00Z`));
}

/** What saving does, in one line. */
function outcome(plan: UnblockPlan, block: Block, roomEnding: boolean): string {
    switch (plan.kind) {
        case 'cancel':
            return 'The block has not started, so it is deleted.';
        case 'end':
            return roomEnding
                ? 'The block ends today. The room is on sale from tonight.'
                : 'The block ends today. The bed is on sale from tonight.';
        case 'end-earlier':
            return `The block will end on ${formatDay(plan.endsOn)}.`;
        case 'start-later':
            return `The block will start on ${formatDay(plan.startsOn)}.`;
        default:
            return `${block.reasonLabel}.`;
    }
}

/** "7 – 11 Dec (5)", or "none". */
function spanText(span: NightSpan | null): string {
    return span ? `${nightsRange(span)} (${nightsIn(span)})` : 'none';
}

/** The rows of a one-block Unblock: the reason, the nights before → after, and the nights to unblock. */
function OneBlockRows({
    block,
    nights,
    plan,
    today,
}: {
    block: Block;
    nights: NightSpan;
    plan: UnblockPlan;
    today: string;
}) {
    const count = nightsIn(nights);

    return (
        <dl className="flex flex-col gap-1 text-sm">
            <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Block</dt>
                <dd>{block.reasonLabel}</dd>
            </div>
            <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Nights</dt>
                <dd className="flex items-center gap-1.5 tabular-nums">
                    <span className="text-muted-foreground line-through">
                        {spanText(block)}
                    </span>
                    <span aria-hidden>→</span>
                    <span className="font-medium">
                        {spanText(nightsLeft(block, plan, today))}
                    </span>
                </dd>
            </div>
            <div className="flex justify-between gap-4">
                <dt className="text-muted-foreground">Unblock</dt>
                <dd className="font-medium tabular-nums">
                    {nightsRange(nights, true)} · {count}{' '}
                    {count === 1 ? 'night' : 'nights'}
                </dd>
            </div>
        </dl>
    );
}
