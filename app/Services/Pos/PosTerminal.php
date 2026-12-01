<?php

namespace App\Services\Pos;

use App\Enums\PermissionEnum;
use App\Features\Pos;
use App\Models\PosTerminalDevice;
use App\Models\Property;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * Reads whether a browser is a registered POS terminal and whether it is locked to the POS.
 *
 * A browser holding a registered, unrevoked device cookie is locked until a password-confirmed exit is recorded in its
 * session (`pos_terminal_unlocked`), so an expired session or a remember-me login on a shared till never lands in the back
 * office. Any other browser is locked only after it started Terminal Mode (`pos_terminal_locked`).
 *
 * Neither lock holds while the POS feature of its property is off: every `/pos` route, the way out included, answers 404
 * then. The lock returns when the feature is back on.
 */
class PosTerminal
{
    public function device(Request $request, ?Property $property = null): ?PosTerminalDevice
    {
        $token = $request->cookie(PosTerminalDevice::COOKIE);

        if (! is_string($token) || $token === '') {
            return null;
        }

        return PosTerminalDevice::query()
            ->when($property !== null, fn ($query) => $query->where('property_id', $property->id))
            ->where('device_token_hash', hash('sha256', $token))
            ->active()
            ->first();
    }

    /**
     * What the locked page shows beside the ways out: the till (only to someone at its property or who may remove it),
     * whether to offer removal, and the password error of a failed try, which the error renderer would otherwise drop.
     *
     * @return array<string, mixed>
     */
    public function lockedPageProps(Request $request): array
    {
        $user = $request->user();
        $device = $this->device($request);
        $canRemove = $user !== null && $device !== null && $this->canRemove($user, $device);
        $isStaffThere = $user !== null && $device !== null && in_array($device->property_id, app(StaffProperties::class)->activePropertyIds($user), true);

        $props = [
            'canRemove' => $canRemove,
            'terminalName' => $canRemove || $isStaffThere ? $device->name : null,
            'errors' => (object) array_map(fn (array $messages): string => $messages[0], $request->session()->get('errors')?->getBag('default')->getMessages() ?? []),
        ];

        // The till's own POS page is where its password exit works, whichever property the URL or the user names.
        if ($isStaffThere) {
            $props['leaveTerminalUrl'] = route('pos.index', ['property' => $device->property], absolute: false);
        }

        return $props;
    }

    /**
     * Whether the user may unregister this till from the locked page: a platform admin, or active staff at its property
     * who hold `pos.manage` there. A cashier's own password must not be enough to remove the shop's till.
     */
    public function canRemove(User $user, PosTerminalDevice $device): bool
    {
        if ($user->is_admin) {
            return true;
        }

        if (! in_array($device->property_id, app(StaffProperties::class)->activePropertyIds($user), true)) {
            return false;
        }

        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($device->property_id);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $user->checkPermissionTo(PermissionEnum::PosManage->value);
        } finally {
            setPermissionsTeamId($previousTeam);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }

    public function isLocked(Request $request, ?Property $property = null): bool
    {
        if (! $request->hasSession()) {
            return false;
        }

        if ($request->session()->get('pos_terminal_locked') === true && $this->sessionLockHolds($request, $property)) {
            return true;
        }

        if ($request->session()->get('pos_terminal_unlocked') === true) {
            return false;
        }

        $device = $this->device($request, $property);

        return $device !== null && Feature::for($device->property)->active(Pos::class);
    }

    /**
     * The session lock belongs to the property where Terminal Mode started. A session without that record falls back to
     * the property in question, and stays locked when there is none.
     */
    private function sessionLockHolds(Request $request, ?Property $property): bool
    {
        $startedAt = $request->session()->get('pos_terminal_property_id');
        $owner = $startedAt !== null ? Property::query()->find($startedAt) : ($property ?? $request->route('property') ?? $request->user()?->property);

        return ! $owner instanceof Property || Feature::for($owner)->active(Pos::class);
    }
}
