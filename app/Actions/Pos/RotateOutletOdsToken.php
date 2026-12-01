<?php

namespace App\Actions\Pos;

use App\Models\PosOutlet;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Issue, rotate or revoke an outlet's public pickup board (ODS) kiosk token so a counter TV can show live order status
 * without a signed-in kitchen session. A refusal writes nothing. See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
class RotateOutletOdsToken
{
    public function __invoke(User $actor, Property $property, PosOutlet $outlet, bool $revoke = false): PosActionResult
    {
        return DB::transaction(function () use ($actor, $property, $outlet, $revoke): PosActionResult {
            $outlet = PosOutlet::query()->where('property_id', $property->id)->whereKey($outlet->id)->lockForUpdate()->first();

            if ($outlet === null || ! $outlet->pos_enabled) {
                return PosActionResult::refused('outlet_invalid');
            }

            $outlet->forceFill(['ods_token' => $revoke ? null : Str::random(32)])->save();

            activity()->performedOn($outlet)->causedBy($actor)
                ->event($revoke ? 'pos.ods_token_revoked' : 'pos.ods_token_rotated')
                ->withProperties(['property_id' => $property->id])
                ->log($revoke ? 'POS pickup board link revoked' : 'POS pickup board link generated');

            return PosActionResult::saved($outlet->refresh());
        });
    }
}
