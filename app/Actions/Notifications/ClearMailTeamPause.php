<?php

namespace App\Actions\Notifications;

use App\Enums\MailTeam;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * An admin clears a team's pause banner after MillionSend reinstated the team. MillionSend sends no event for that, so
 * it is cleared by hand. Returns false, and changes nothing, when no pause is recorded.
 * See docs/38-guest-emails/08-deliverability.md#when-millionsend-pauses.
 */
class ClearMailTeamPause
{
    public function __invoke(User $admin, MailTeam $team): bool
    {
        $cleared = DB::transaction(function () use ($admin, $team): bool {
            $settings = PlatformSetting::query()->lockForUpdate()->findOrFail(1);
            $pausedAt = $settings->getAttribute($team->pausedColumn());

            if ($pausedAt === null) {
                return false;
            }

            $settings->forceFill([$team->pausedColumn() => null])->save();

            activity()
                ->performedOn($settings)
                ->causedBy($admin)
                ->event('updated')
                ->withProperties(['team' => $team->value, 'paused_at' => $pausedAt->toIso8601String()])
                ->log('Mail team pause cleared');

            return true;
        });

        if ($cleared) {
            Cache::forget(PlatformSettings::CACHE_KEY);
        }

        return $cleared;
    }
}
