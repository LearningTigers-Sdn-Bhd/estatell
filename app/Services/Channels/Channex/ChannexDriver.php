<?php

namespace App\Services\Channels\Channex;

use App\Services\Channels\ChannelManagerDriver;
use App\Services\Channels\ChannelStructureSyncFailed;
use Closure;

/**
 * The Channex implementation of every channel manager call.
 */
class ChannexDriver implements ChannelManagerDriver
{
    private const PAGE_SIZE = 100;

    /** Stops a list that never ends. */
    private const MAX_PAGES = 100;

    public function __construct(private readonly ChannexClient $client) {}

    public function adapter(string $adapterCode): array
    {
        return $this->client->get('/channels/adapter', ['code' => $adapterCode])['data'] ?? [];
    }

    public function adapters(): array
    {
        return array_values($this->client->get('/channels/list')['data'] ?? []);
    }

    public function syncStructure(array $structure, ?Closure $onProgress = null): array
    {
        $partial = ['property_id' => null, 'room_types' => []];
        $total = 1 + count($structure['room_types']) + array_sum(array_map(fn (array $roomType): int => count($roomType['rate_plans']), $structure['room_types']));
        $done = 0;
        $progress = function () use (&$done, $total, $onProgress): void {
            $done++;

            if ($onProgress !== null) {
                $onProgress($done, $total);
            }
        };

        try {
            ['id' => $propertyId, 'max_room_types' => $maxRoomTypes, 'max_rate_plans' => $maxRatePlans] = $this->upsertProperty($structure['property']);
            $partial['property_id'] = $propertyId;
            $this->assertWithinLimits($structure, $maxRoomTypes, $maxRatePlans, $partial);
            $progress();
            $existingPlans = $this->existingRatePlans($propertyId);

            foreach ($structure['room_types'] as $roomTypeKey => $roomType) {
                $roomTypeId = $this->upsert('/room_types', 'room_type', $roomType['external_id'], [...$roomType['payload'], 'property_id' => $propertyId]);
                $partial['room_types'][$roomTypeKey] = ['id' => $roomTypeId, 'rate_plans' => []];
                $progress();

                foreach ($roomType['rate_plans'] as $ratePlanKey => $ratePlan) {
                    $partial['room_types'][$roomTypeKey]['rate_plans'][$ratePlanKey] = $this->upsertRatePlan($existingPlans, $ratePlan, $propertyId, $roomTypeId);
                    $progress();
                }
            }
        } catch (ChannexRetryLater $exception) {
            throw new ChannelStructureSyncFailed(__('The Channel Manager is busy or not reachable. Try again in a minute.'), $partial, retryLater: true, previous: $exception);
        } catch (ChannexRequestFailed $exception) {
            throw new ChannelStructureSyncFailed($this->failureMessage($exception), $partial, previous: $exception);
        }

        return ['property_id' => $propertyId, 'room_types' => $partial['room_types']];
    }

    /**
     * Channex deletes a plan that an OTA channel has mapped, and the mapping is lost (seen on staging 2026-10-21), so the
     * check is ours: a plan that any channel of the property maps is not deleted. A plan Channex no longer has is gone.
     * A plan whose property cannot be found is not deleted either, because the check cannot be made.
     */
    public function removeRatePlan(string $externalRatePlanId): void
    {
        try {
            $plan = $this->client->get("/rate_plans/{$externalRatePlanId}");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status === 404) {
                return;
            }

            throw $exception;
        }

        $propertyId = $plan['data']['relationships']['property']['data']['id'] ?? null;

        if (! is_string($propertyId)) {
            throw new ChannexRequestFailed('The Channel Manager did not say which property the rate plan belongs to.', 422);
        }

        $this->assertNotMappedToChannel($externalRatePlanId, $propertyId);
        $this->remove("/rate_plans/{$externalRatePlanId}");
    }

    public function removeRoomType(string $externalRoomTypeId): void
    {
        $this->remove("/room_types/{$externalRoomTypeId}");
    }

    public function pushRestrictions(array $values): ?string
    {
        return $this->push('/restrictions', $values);
    }

    public function pushAvailability(array $values): ?string
    {
        return $this->push('/availability', $values);
    }

    public function availability(string $externalPropertyId, string $from, string $to): array
    {
        return $this->client->get('/availability', ['filter' => $this->between($externalPropertyId, $from, $to)])['data'] ?? [];
    }

    /**
     * `stop_sell` is read as `stop_sell_manual`: Channex reads a day with no free room or no price as stopped whatever
     * was sent, so only the manual value says what we sent.
     */
    public function restrictions(string $externalPropertyId, string $from, string $to): array
    {
        $plans = $this->client->get('/restrictions', ['filter' => [...$this->between($externalPropertyId, $from, $to), 'restrictions' => 'rate,stop_sell_manual,closed_to_arrival,closed_to_departure,min_stay_arrival,max_stay']])['data'] ?? [];

        return array_map(fn (array $days): array => array_map(function (array $day): array {
            if (array_key_exists('stop_sell_manual', $day)) {
                $day['stop_sell'] = $day['stop_sell_manual'];
                unset($day['stop_sell_manual']);
            }

            return $day;
        }, $days), array_filter($plans, is_array(...)));
    }

    /**
     * @return array<string, mixed>
     */
    private function between(string $externalPropertyId, string $from, string $to): array
    {
        return ['property_id' => $externalPropertyId, 'date' => ['gte' => $from, 'lte' => $to]];
    }

    /**
     * Every page is read: the feed gives 10 revisions by default, so revisions that cannot be saved would hide the
     * newer ones behind them.
     */
    public function fetchRevisions(?string $externalPropertyId): array
    {
        return $this->allPages('/booking_revisions/feed', [
            ...($externalPropertyId === null ? [] : ['filter' => ['property_id' => $externalPropertyId]]),
            'order' => ['inserted_at' => 'asc'],
        ]);
    }

    /**
     * A 404 means Channex no longer has the revision, so there is nothing left to acknowledge.
     */
    public function acknowledge(string $externalRevisionId): void
    {
        try {
            $this->client->post("/booking_revisions/{$externalRevisionId}/ack");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    public function testConnection(string $adapterCode, array $settings): array
    {
        $data = $this->client->post('/channels/test_connection', ['channel' => $adapterCode, 'settings' => $settings])['data'] ?? [];

        return ['success' => ($data['success'] ?? false) === true, 'errors' => $data['errors'] ?? null];
    }

    public function connectionDetails(string $adapterCode, array $settings): array
    {
        $data = $this->client->post('/channels/connection_details', ['channel' => $adapterCode, 'settings' => $settings])['data'] ?? [];

        return ['hotels' => array_values($data['attributes']['hotels'] ?? [])];
    }

    public function mappingDetails(string $adapterCode, array $settings): array
    {
        return $this->client->post('/channels/mapping_details', ['channel' => $adapterCode, 'settings' => $settings])['data'] ?? [];
    }

    public function createChannel(array $payload): array
    {
        $data = $this->client->post('/channels', ['channel' => $payload])['data'] ?? [];

        return ['id' => $data['id'] ?? null, ...($data['attributes'] ?? [])];
    }

    public function channels(string $externalPropertyId): array
    {
        return $this->allPages('/channels', ['filter' => ['property_id' => $externalPropertyId]]);
    }

    public function channel(string $externalChannelId): array
    {
        $data = $this->client->get("/channels/{$externalChannelId}")['data'] ?? [];

        return ['id' => $data['id'] ?? $externalChannelId, ...($data['attributes'] ?? [])];
    }

    public function updateChannel(string $externalChannelId, array $payload): array
    {
        $data = $this->client->put("/channels/{$externalChannelId}", ['channel' => $payload])['data'] ?? [];

        return ['id' => $data['id'] ?? $externalChannelId, ...($data['attributes'] ?? [])];
    }

    public function activate(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/activate");
    }

    public function readiness(string $externalChannelId): array
    {
        $data = $this->client->post("/channels/{$externalChannelId}/check_readiness")['data'] ?? [];

        return is_array($data) && array_is_list($data) ? array_values(array_filter($data, is_array(...))) : [];
    }

    public function deactivate(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/deactivate");
    }

    /**
     * A 404 means Channex no longer has the connection, so there is nothing left to remove.
     */
    public function deleteChannel(string $externalChannelId): void
    {
        try {
            $this->client->delete("/channels/{$externalChannelId}");
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    public function loadFutureReservations(string $externalChannelId): void
    {
        $this->client->post("/channels/{$externalChannelId}/execute/load_future_reservations");
    }

    public function recentMessageThreads(): array
    {
        $data = $this->client->get('/message_threads', ['order' => ['last_message_received_at' => 'desc'], 'pagination' => ['page' => 1, 'limit' => self::PAGE_SIZE]])['data'] ?? [];

        return array_values(array_map($this->withRelations(...), array_filter($data, is_array(...))));
    }

    public function messageThread(string $externalThreadId): array
    {
        return $this->withRelations($this->client->get("/message_threads/{$externalThreadId}")['data'] ?? []);
    }

    public function threadMessages(string $externalThreadId): array
    {
        $messages = $this->allPages("/message_threads/{$externalThreadId}/messages", ['order' => ['inserted_at' => 'asc']]);
        usort($messages, fn (array $a, array $b): int => strcmp((string) ($a['inserted_at'] ?? ''), (string) ($b['inserted_at'] ?? '')));

        return $messages;
    }

    public function sendMessage(string $externalThreadId, string $text): array
    {
        $data = $this->client->post("/message_threads/{$externalThreadId}/messages", ['message' => ['message' => $text]])['data'] ?? [];

        return ['id' => $data['id'] ?? null, ...($data['attributes'] ?? [])];
    }

    public function recentReviews(): array
    {
        $data = $this->client->get('/reviews', ['order' => ['received_at' => 'desc'], 'pagination' => ['page' => 1, 'limit' => self::PAGE_SIZE]])['data'] ?? [];

        return array_values(array_map($this->withRelations(...), array_filter($data, is_array(...))));
    }

    public function review(string $externalReviewId): array
    {
        return $this->withRelations($this->client->get("/reviews/{$externalReviewId}")['data'] ?? []);
    }

    public function replyToReview(string $externalReviewId, string $text): array
    {
        return $this->withRelations($this->client->post("/reviews/{$externalReviewId}/reply", ['reply' => ['reply' => $text]])['data'] ?? []);
    }

    /**
     * An item with its id, its attributes, and the ids of its property, booking and channel relationships.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function withRelations(array $item): array
    {
        $relations = is_array($item['relationships'] ?? null) ? $item['relationships'] : [];
        $id = fn (string $name): ?string => is_string($relations[$name]['data']['id'] ?? null) ? $relations[$name]['data']['id'] : null;

        return [
            ...(is_array($item['attributes'] ?? null) ? $item['attributes'] : []),
            'id' => $item['id'] ?? null,
            'property_id' => $id('property') ?? ($item['attributes']['property_id'] ?? null),
            'booking_id' => $id('booking'),
            'channel_id' => $id('channel'),
        ];
    }

    /**
     * The items of every page of a list, each with its id and attributes.
     *
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function allPages(string $path, array $query): array
    {
        $items = [];

        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $data = $this->client->get($path, [...$query, 'pagination' => ['page' => $page, 'limit' => self::PAGE_SIZE]])['data'] ?? [];

            foreach ($data as $item) {
                $items[] = ['id' => $item['id'] ?? null, ...($item['attributes'] ?? [])];
            }

            if (count($data) < self::PAGE_SIZE) {
                break;
            }
        }

        return $items;
    }

    /**
     * Channex answers 200 even when it rejects a value, and lists the rejects in `meta.warnings`. A warning is a
     * refusal here, so the change is not marked sent.
     *
     * @param  list<array<string, mixed>>  $values
     */
    private function push(string $path, array $values): ?string
    {
        $response = $this->client->post($path, ['values' => $values]);
        $warnings = $response['meta']['warnings'] ?? [];

        if ($warnings !== []) {
            throw new ChannexRequestFailed('The Channel Manager rejected some values.', 422, ['details' => $warnings]);
        }

        $taskId = $response['data'][0]['id'] ?? null;

        return is_string($taskId) ? $taskId : null;
    }

    /**
     * Create the property, or update it. The group is set on create only. Checks the limits Channex reports.
     *
     * @param  array{external_id: string|null, payload: array<string, mixed>}  $property
     * @return array{id: string, max_room_types: int|null, max_rate_plans: int|null}
     */
    private function upsertProperty(array $property): array
    {
        $payload = $property['payload'];

        if ($property['external_id'] !== null) {
            unset($payload['group_id']);
        }

        $response = $property['external_id'] === null
            ? $this->client->post('/properties', ['property' => $payload])
            : $this->client->put("/properties/{$property['external_id']}", ['property' => $payload]);

        $attributes = $response['data']['attributes'] ?? [];

        return [
            'id' => $this->idOf($response),
            'max_room_types' => isset($attributes['max_count_of_room_types']) ? (int) $attributes['max_count_of_room_types'] : null,
            'max_rate_plans' => isset($attributes['max_count_of_rate_plans']) ? (int) $attributes['max_count_of_rate_plans'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $structure
     * @param  array{property_id: string|null, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}  $partial
     *
     * @throws ChannelStructureSyncFailed
     */
    private function assertWithinLimits(array $structure, ?int $maxRoomTypes, ?int $maxRatePlans, array $partial): void
    {
        $ratePlans = array_sum(array_map(fn (array $roomType): int => count($roomType['rate_plans']), $structure['room_types']));

        if ($maxRoomTypes !== null && count($structure['room_types']) > $maxRoomTypes) {
            throw new ChannelStructureSyncFailed(__('The Channel Manager allows :max room types for this property, and :count were to be sent.', ['max' => $maxRoomTypes, 'count' => count($structure['room_types'])]), $partial);
        }

        if ($maxRatePlans !== null && $ratePlans > $maxRatePlans) {
            throw new ChannelStructureSyncFailed(__('The Channel Manager allows :max rate plans for this property, and :count were to be sent.', ['max' => $maxRatePlans, 'count' => $ratePlans]), $partial);
        }
    }

    /**
     * The rate plans Channex holds for the property, as the truth for this sync: by id and by title. A plan is found by
     * its saved id, or by its title when the id is lost (a sync that stopped before it saved the new id, or a plan made
     * by hand). Titles are unique per property at Channex.
     *
     * @return array{by_id: array<string, array{id: string, title: string, sell_mode: string}>, by_title: array<string, array{id: string, title: string, sell_mode: string}>}
     */
    private function existingRatePlans(string $propertyId): array
    {
        $byId = [];
        $byTitle = [];

        for ($page = 1; $page <= 20; $page++) {
            $response = $this->client->get('/rate_plans', ['filter' => ['property_id' => $propertyId], 'pagination' => ['page' => $page, 'limit' => 100]]);
            $items = $response['data'] ?? [];

            foreach ($items as $item) {
                $plan = ['id' => (string) $item['id'], 'title' => (string) ($item['attributes']['title'] ?? ''), 'sell_mode' => (string) ($item['attributes']['sell_mode'] ?? '')];
                $byId[$plan['id']] = $plan;
                $byTitle[$plan['title']] = $plan;
            }

            if (count($items) < 100) {
                break;
            }
        }

        return ['by_id' => $byId, 'by_title' => $byTitle];
    }

    /**
     * Refuse to delete a rate plan that a channel (an OTA connection) of the property has mapped, or whose child plan a
     * channel has mapped: Channex would delete it and drop the OTA mapping. Mapping one occupancy of a per-person plan
     * in the Channex dashboard makes Channex create a hidden child plan of ours (derived, one occupancy) and map the OTA
     * rate to that child, so the channel lists the child's id, not ours, and no list of rate plans shows the child. For
     * every id a channel maps, the plan is read and its parents followed up to ours. Throws a 409 that names the channel.
     *
     * @throws ChannexRequestFailed
     */
    private function assertNotMappedToChannel(string $externalRatePlanId, string $propertyId): void
    {
        $parents = [];

        for ($page = 1; $page <= 20; $page++) {
            $response = $this->client->get('/channels', ['filter' => ['property_id' => $propertyId], 'pagination' => ['page' => $page, 'limit' => 100]]);
            $channels = $response['data'] ?? [];

            foreach ($channels as $channel) {
                if (! is_array($channel)) {
                    continue;
                }

                foreach ($channel['attributes']['rate_plans'] ?? [] as $mapping) {
                    $mappedId = $mapping['rate_plan_id'] ?? null;

                    if (is_string($mappedId) && $this->isSelfOrChildOf($mappedId, $externalRatePlanId, $parents)) {
                        $title = (string) ($channel['attributes']['title'] ?? $channel['attributes']['channel'] ?? 'a channel');

                        throw new ChannexRequestFailed("The rate plan is mapped on {$title}.", 409, ['details' => ['channel' => ["is mapped on {$title}"]]]);
                    }
                }
            }

            if (count($channels) < 100) {
                return;
            }
        }
    }

    /**
     * Whether a rate plan is the given plan or one of its descendants, following `parent_rate_plan` up at most 5 steps.
     * `$parents` remembers what was read: plan id => parent id or null.
     *
     * @param  array<string, string|null>  $parents
     */
    private function isSelfOrChildOf(string $planId, string $ancestorId, array &$parents): bool
    {
        for ($step = 0; $step < 5 && $planId !== null; $step++) {
            if ($planId === $ancestorId) {
                return true;
            }

            if (! array_key_exists($planId, $parents)) {
                try {
                    $plan = $this->client->get("/rate_plans/{$planId}");
                    $parent = $plan['data']['relationships']['parent_rate_plan']['data']['id'] ?? null;
                    $parents[$planId] = is_string($parent) ? $parent : null;
                } catch (ChannexRequestFailed $exception) {
                    if ($exception->status !== 404) {
                        throw $exception;
                    }

                    $parents[$planId] = null;
                }
            }

            $planId = $parents[$planId];
        }

        return false;
    }

    /**
     * Update a rate plan, or create it. Channex does not allow `sell_mode` to change on a plan, so a plan that Channex
     * holds in another mode is deleted and created again under the same title (the delete comes first, because titles
     * are unique per property). Channex refuses the delete while an OTA uses the plan, and `force` is never sent: the
     * refusal is the admin's cue to unmap it first.
     *
     * @param  array{by_id: array<string, array{id: string, title: string, sell_mode: string}>, by_title: array<string, array{id: string, title: string, sell_mode: string}>}  $existing
     * @param  array{external_id: string|null, payload: array<string, mixed>}  $ratePlan
     */
    private function upsertRatePlan(array $existing, array $ratePlan, string $propertyId, string $roomTypeId): string
    {
        $payload = [...$ratePlan['payload'], 'property_id' => $propertyId, 'room_type_id' => $roomTypeId];
        $found = $existing['by_id'][$ratePlan['external_id']] ?? $existing['by_title'][$payload['title']] ?? null;

        if ($found !== null && $found['sell_mode'] !== $payload['sell_mode']) {
            $this->assertNotMappedToChannel($found['id'], $propertyId);
            $this->remove("/rate_plans/{$found['id']}");
            $found = null;
        }

        return $found === null
            ? $this->idOf($this->client->post('/rate_plans', ['rate_plan' => $payload]))
            : $this->idOf($this->client->put("/rate_plans/{$found['id']}", ['rate_plan' => $payload]));
    }

    /**
     * Update a record, or create it. A record that Channex no longer has (removed by hand in its dashboard) is created
     * again instead of failing the whole sync.
     *
     * @param  array<string, mixed>  $payload
     */
    private function upsert(string $path, string $key, ?string $externalId, array $payload): string
    {
        if ($externalId !== null) {
            try {
                return $this->idOf($this->client->put("{$path}/{$externalId}", [$key => $payload]));
            } catch (ChannexRequestFailed $exception) {
                if ($exception->status !== 404) {
                    throw $exception;
                }
            }
        }

        return $this->idOf($this->client->post($path, [$key => $payload]));
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function idOf(array $response): string
    {
        return (string) ($response['data']['id'] ?? throw new ChannexRequestFailed('The Channel Manager answered without an id.', 502));
    }

    /**
     * A 404 means it is already gone, which is what the caller wants.
     */
    private function remove(string $path): void
    {
        try {
            $this->client->delete($path);
        } catch (ChannexRequestFailed $exception) {
            if ($exception->status !== 404) {
                throw $exception;
            }
        }
    }

    private function failureMessage(ChannexRequestFailed $exception): string
    {
        $details = $exception->errors['details'] ?? null;

        return $details === null
            ? __('The Channel Manager refused the request (:status).', ['status' => $exception->status])
            : __('The Channel Manager refused the request (:status): :details', ['status' => $exception->status, 'details' => json_encode($details, JSON_UNESCAPED_UNICODE)]);
    }
}
