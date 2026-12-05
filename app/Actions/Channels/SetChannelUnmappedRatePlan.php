<?php

namespace App\Actions\Channels;

use App\Models\ChannelConnection;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

class SetChannelUnmappedRatePlan
{
    /**
     * Choose the rate plan that bookings on an OTA rate not mapped at the channel manager are saved on, or null to refuse
     * them. The plan must be on the channel manager for this property. Nothing is sent to the channel manager: the
     * choice is only read when a booking arrives. See docs/21-channels/05-booking-ingestion.md.
     */
    public function __invoke(User $admin, ChannelConnection $connection, ?int $ratePlanId): ChannelActionResult
    {
        $connection->loadMissing('otaChannel', 'channelProperty.property');

        if ($ratePlanId !== null && ! $connection->channelProperty->ratePlanMappings()->where('rate_plan_id', $ratePlanId)->exists()) {
            return ChannelActionResult::failed(__('That rate plan is not on the Channel Manager for this property. Reload the page and try again.'));
        }

        $before = $connection->unmapped_rate_plan_id;

        if ($before === $ratePlanId) {
            return ChannelActionResult::ok(__('Nothing changed.'));
        }

        $connection->update(['unmapped_rate_plan_id' => $ratePlanId]);

        activity()
            ->performedOn($connection->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.unmapped_rate_plan')
            ->withProperties(['connection_id' => $connection->id, 'old' => $before, 'new' => $ratePlanId])
            ->log('Rate plan for unmapped OTA rates changed');

        return ChannelActionResult::ok($ratePlanId === null
            ? __(':channel bookings on unmapped rates will be refused.', ['channel' => $connection->otaChannel->name])
            : __(':channel bookings on unmapped rates will be saved on :plan.', ['channel' => $connection->otaChannel->name, 'plan' => $connection->unmappedRatePlan()->value('name')]));
    }
}
