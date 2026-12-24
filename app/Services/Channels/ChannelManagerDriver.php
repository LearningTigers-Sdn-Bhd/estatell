<?php

namespace App\Services\Channels;

use App\Services\Channels\Channex\ChannexRequestFailed;
use App\Services\Channels\Channex\ChannexRetryLater;
use Closure;

/**
 * What every channel manager provider must do. The signatures are a first cut: the commits that build each call
 * (structure sync, ARI, bookings, the Channel API) may tighten the array shapes but keep the names.
 */
interface ChannelManagerDriver
{
    /**
     * Create or update the property, its room types and its rate plans at the provider. A missing `external_id`
     * creates, a present one updates. It never removes anything. If it stops part-way it throws
     * `ChannelStructureSyncFailed` with the ids saved so far.
     *
     * @param  array{property: array{external_id: string|null, payload: array<string, mixed>}, room_types: array<int, array{external_id: string|null, payload: array<string, mixed>, rate_plans: array<int, array{external_id: string|null, payload: array<string, mixed>}>}>}  $structure
     *                                                                                                                                                                                                                                                                                      `$onProgress` is called with the steps done and the steps in all, after the property, each room type and each rate plan.
     * @param  (Closure(int, int): void)|null  $onProgress
     * @return array{property_id: string, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}
     *
     * @throws ChannelStructureSyncFailed
     */
    public function syncStructure(array $structure, ?Closure $onProgress = null): array;

    /**
     * Remove a rate plan at the provider. The provider refuses while an OTA still uses it.
     */
    public function removeRatePlan(string $externalRatePlanId): void;

    /**
     * Remove a room type at the provider. The provider refuses while an OTA still uses it.
     */
    public function removeRoomType(string $externalRoomTypeId): void;

    /**
     * Send rates and restrictions in one call: the `values` of the provider's `/restrictions` message. Returns the
     * provider's task id, if any.
     *
     * @param  list<array<string, mixed>>  $values
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function pushRestrictions(array $values): ?string;

    /**
     * Send free units in one call: the `values` of the provider's `/availability` message. Returns the task id.
     *
     * @param  list<array<string, mixed>>  $values
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function pushAvailability(array $values): ?string;

    /**
     * The free units the provider holds, by its room type id and date.
     *
     * @return array<string, array<string, int>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function availability(string $externalPropertyId, string $from, string $to): array;

    /**
     * The prices and restrictions the provider holds, by its rate plan id and date. `stop_sell` is the value that was
     * sent, not a day closed only because it has no free room.
     *
     * @return array<string, array<string, array<string, mixed>>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function restrictions(string $externalPropertyId, string $from, string $to): array;

    /**
     * Get every booking revision that is not acknowledged yet, oldest first: of one property, or of the whole account
     * when the id is null.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function fetchRevisions(?string $externalPropertyId): array;

    /**
     * Tell the provider a revision is saved. Call it only after the booking is stored.
     */
    public function acknowledge(string $externalRevisionId): void;

    /**
     * Every OTA the provider can connect: each has a `code`, a `title`, a `mapping_mode`, its `params` and its `rate_params`.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function adapters(): array;

    /**
     * The connection and mapping form fields of one OTA adapter.
     *
     * @return array<string, mixed>
     */
    public function adapter(string $adapterCode): array;

    /**
     * Check the OTA settings without saving a connection. The provider asks the OTA, so this needs no property.
     *
     * @param  array<string, mixed>  $settings
     * @return array{success: bool, errors: mixed}
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function testConnection(string $adapterCode, array $settings): array;

    /**
     * The hotels an OTA login can use, each with its `contracts`. For an OTA that connects by contract (Hotelbeds), this
     * comes before the test. It needs no property and saves nothing. `hotels` follow Channex: `id`, `title`, `contracts`.
     *
     * @param  array<string, mixed>  $settings
     * @return array{hotels: list<array<string, mixed>>}
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function connectionDetails(string $adapterCode, array $settings): array;

    /**
     * The OTA rooms and rates a connection can map to, read from the OTA with the connection settings. It needs no
     * channel at the provider. The shape follows Channex: `pricing_type` and `rooms`, each with its `rates`.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function mappingDetails(string $adapterCode, array $settings): array;

    /**
     * Create the OTA connection at the provider. It starts disabled. Returns the provider's channel with its `id`.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function createChannel(array $payload): array;

    /**
     * The OTA connections of a property as the provider holds them, each with its `id`.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function channels(string $externalPropertyId): array;

    /**
     * One OTA connection as the provider holds it, with its `id`, `settings` and `rate_plans`.
     *
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function channel(string $externalChannelId): array;

    /**
     * Change the OTA connection at the provider. A `rate_plans` list replaces the whole mapping set
     * there, and `settings` replaces all settings.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function updateChannel(string $externalChannelId, array $payload): array;

    /**
     * Start the connection: the provider sends the OTA its current availability, rates and restrictions and starts
     * collecting bookings. It refuses a connection with no rate mapping.
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function activate(string $externalChannelId): void;

    /**
     * What still blocks the connection from starting, each with its `entity`, `field`, `error_code` and `title`. An empty
     * list means it is ready. It changes nothing.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function readiness(string $externalChannelId): array;

    /**
     * Stop the connection. The provider keeps it and its mapping.
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function deactivate(string $externalChannelId): void;

    /**
     * Remove the connection and its mapping at the provider. It must be deactivated first. A connection the provider no
     * longer has is gone already. Bookings the connection brought are kept.
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function deleteChannel(string $externalChannelId): void;

    /**
     * Ask the OTA for its upcoming bookings. They arrive as booking revisions.
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function loadFutureReservations(string $externalChannelId): void;

    /**
     * The guest chats of the whole account changed most recently, newest first, up to 100. Each has its `id`, its
     * attributes, and `property_id`, `booking_id` and `channel_id` from its relationships. The provider answers 403
     * when no property has its messages app.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function recentMessageThreads(): array;

    /**
     * One guest chat, in the same shape as `recentMessageThreads()`.
     *
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function messageThread(string $externalThreadId): array;

    /**
     * Every message of a guest chat, oldest first, each with its `id` and attributes.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function threadMessages(string $externalThreadId): array;

    /**
     * Send a message to the guest of a chat. Returns the message the provider saved, with its `id`.
     *
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function sendMessage(string $externalThreadId, string $text): array;

    /**
     * The reviews of the whole account received most recently, newest first, up to 100. Each has its `id`, its
     * attributes, and `property_id`, `booking_id` and `channel_id` from its relationships.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function recentReviews(): array;

    /**
     * One review, in the same shape as `recentReviews()`.
     *
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function review(string $externalReviewId): array;

    /**
     * Send the hotel's public reply to a review. Returns the review as the provider has it now.
     *
     * @return array<string, mixed>
     *
     * @throws ChannexRetryLater when the provider cannot take it now
     * @throws ChannexRequestFailed when the provider refuses it
     */
    public function replyToReview(string $externalReviewId, string $text): array;
}
