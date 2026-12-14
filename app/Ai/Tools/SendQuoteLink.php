<?php

namespace App\Ai\Tools;

use App\Actions\Concierge\CreateConciergeQuote;
use App\Actions\Concierge\ReplaceConciergeQuotes;
use App\Data\Kiosk\KioskWalkInData;
use App\Data\Kiosk\KioskWalkInRoomData;
use App\Models\AiThread;
use App\Models\AiTurn;
use App\Models\ConciergeQuoteRoom;
use App\Models\Property;
use App\Services\Concierge\ConciergeRoomSet;
use App\Services\Concierge\ConciergeRoomSetRoom;
use App\Services\Concierge\ConciergeRoomSets;
use App\Services\Property\GuestAges;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Make a quote link for a room, or a room set, the guest chose from `CheckRoomsAndPrices`. For a set the model sends
 * only its room type ids: the set is worked out again (`ConciergeRoomSets`), so who sleeps where and the price come
 * from the server. Nothing is booked: the guest books on the
 * link's page. The chat draws the link as a card from this result, and `RecordAiTurn` links the quote to the turn by its
 * `quote_id`. A chat API thread has no cards, so there the model writes the url in its reply. A new link ends the
 * thread's earlier open links, so the guest cannot book old dates. See docs/35-ai-assistant/03-places-and-routes.md#quote-links.
 */
class SendQuoteLink implements Tool
{
    public function __construct(
        private readonly Property $property,
        private readonly CreateConciergeQuote $create,
        private readonly ReplaceConciergeQuotes $replace,
        private readonly GuestAges $ages,
        private readonly ConciergeRoomSets $roomSets,
        private readonly ?AiThread $thread = null,
        private readonly bool $linkInReply = false,
    ) {}

    public function description(): Stringable|string
    {
        $link = $this->linkInReply
            ? 'This chat shows no cards, so write the url from the result in your reply.'
            : 'The guest sees the link as a card, so do not repeat the link in your reply.';

        return 'Make a booking link for one room or one room set the guest chose from CheckRoomsAndPrices, with the same dates, adults and child_ages. For a room set, pass the room_type_ids of the set instead of room_type_id. Nothing is booked until the guest books on the link, which lasts 24 hours. A new link replaces the earlier links in this chat, which stop working. When the guest already named the room, plan, dates and party and asks for the link, call CheckRoomsAndPrices for the ids, then send this link in the same turn without listing the other rooms. '.$link;
    }

    public function handle(Request $request): Stringable|string
    {
        $input = $request->validate([
            'room_type_id' => ['required_without:room_type_ids', 'integer'],
            'room_type_ids' => ['sometimes', 'array', 'min:1', 'max:10'],
            'room_type_ids.*' => ['integer'],
            'rate_plan_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:20'],
            'child_ages' => ['sometimes', 'array', 'max:10'],
            'child_ages.*' => ['integer', 'min:0', 'max:17'],
        ]);
        $party = $this->ages->split($this->property, (int) $input['adults'], array_values(array_map('intval', $input['child_ages'] ?? [])));
        $arrival = CarbonImmutable::createFromFormat('Y-m-d', $input['arrival_date'])->startOfDay();
        $departure = CarbonImmutable::createFromFormat('Y-m-d', $input['departure_date'])->startOfDay();
        $typeIds = array_values(array_map('intval', $input['room_type_ids'] ?? [$input['room_type_id']]));
        $rooms = count($typeIds) === 1
            ? [new KioskWalkInRoomData($typeIds[0], $party['adults'], $party['childAges'])]
            : $this->setRooms($arrival, $departure, $party['adults'], $party['childAges'], $typeIds, (int) $input['rate_plan_id']);

        if (is_string($rooms)) {
            return (string) json_encode(['sent' => false, 'note' => $rooms]);
        }

        $result = ($this->create)($this->property, (int) $input['rate_plan_id'], $arrival, $departure, $rooms);

        if ($result->quote === null) {
            return (string) json_encode(['sent' => false, 'note' => match ($result->refusal) {
                'outside_window' => 'Those dates cannot be quoted. Ask for other dates.',
                'no_room_available' => 'That room is no longer free for those dates. Check rooms again.',
                'too_many_rooms' => 'This party needs more rooms than a chat quote can hold. Hand over for a group booking.',
                default => 'The dates are not valid. Check them with the guest.',
            }]);
        }

        $quote = $result->quote->load(['rooms.roomType', 'rooms.children', 'ratePlan']);
        $replaced = $this->thread === null ? 0 : ($this->replace)(
            $this->property->id,
            array_values(AiTurn::query()->where('ai_thread_id', $this->thread->id)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()),
            $quote->id,
        );

        return (string) json_encode([
            'sent' => true,
            'quote_id' => $quote->id,
            'url' => route('concierge.quote', ['property' => $this->property->code, 'quote' => $quote->token]),
            'room' => ConciergeRoomSet::labelFor(array_values($quote->rooms->map(fn (ConciergeQuoteRoom $room): string => $room->roomType->name)->all())),
            'rooms' => array_values($quote->rooms->map(fn (ConciergeQuoteRoom $room): array => [
                'room' => $room->roomType->name,
                'adults' => $room->adults,
                'child_ages' => array_values($room->children->map(fn ($child): int => $child->age)->all()),
            ])->all()),
            'plan' => $quote->ratePlan->name,
            'arrival_date' => $quote->arrival_date->toDateString(),
            'departure_date' => $quote->departure_date->toDateString(),
            'adults' => $party['adults'],
            'child_ages' => $party['childAges'],
            'total' => (string) $quote->quoted_total,
            'currency' => $this->property->settings->currency,
            'expires_at' => $quote->expires_at->toIso8601String(),
            'earlier_link_replaced' => $replaced > 0,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The rooms of the room set with these room type ids and plan, as `ConciergeRoomSets` offers it for the party now,
     * or the note to give the model when it offers no such set.
     *
     * @param  list<int>  $childAges
     * @param  list<int>  $typeIds
     * @return non-empty-list<KioskWalkInRoomData>|string
     */
    private function setRooms(CarbonImmutable $arrival, CarbonImmutable $departure, int $adults, array $childAges, array $typeIds, int $ratePlanId): array|string
    {
        $sets = $this->roomSets->forParty($this->property, new KioskWalkInData($arrival, (int) $arrival->diffInDays($departure), $adults, $childAges));

        if ($sets->overLimit) {
            return 'This party needs more rooms than a chat quote can hold. Hand over for a group booking.';
        }
        sort($typeIds);
        $set = array_find($sets->sets, fn (ConciergeRoomSet $set): bool => $set->roomTypeIds() === $typeIds
            && array_any($set->plans, fn ($plan): bool => $plan->ratePlan->id === $ratePlanId));

        if ($set === null) {
            return 'That room set is not offered for this party and plan now. Check rooms again.';
        }

        return array_map(fn (ConciergeRoomSetRoom $room): KioskWalkInRoomData => $room->toWalkInRoom(), $set->rooms);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'room_type_id' => $schema->integer()->description('room_type_id from CheckRoomsAndPrices, for one room. Leave out for a room set.'),
            'room_type_ids' => $schema->array()->items($schema->integer())->description('For a room set: its room_type_ids from CheckRoomsAndPrices. Leave out for one room.'),
            'rate_plan_id' => $schema->integer()->description('rate_plan_id from CheckRoomsAndPrices.')->required(),
            'arrival_date' => $schema->string()->description('Arrival date, YYYY-MM-DD.')->required(),
            'departure_date' => $schema->string()->description('Departure date, YYYY-MM-DD.')->required(),
            'adults' => $schema->integer()->description('Number of adults.')->required(),
            'child_ages' => $schema->array()->items($schema->integer())->description('The age of each child, 0 to 17, as passed to CheckRoomsAndPrices. Leave out when no children are coming.'),
        ];
    }
}
