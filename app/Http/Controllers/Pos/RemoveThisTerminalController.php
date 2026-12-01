<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\RevokePosTerminalDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ExitPosTerminalModeRequest;
use App\Models\PosTerminalDevice;
use App\Services\Pos\PosTerminal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Unregisters the till this browser is, from the locked page: revokes the device and drops its cookie, so later sign-ins
 * are not locked. The URL carries no property, because a platform admin on a till has none. See
 * docs/34-native-pos/01-overview.md.
 */
class RemoveThisTerminalController extends Controller
{
    public function __invoke(ExitPosTerminalModeRequest $request, PosTerminal $terminal, RevokePosTerminalDevice $revokePosTerminalDevice): RedirectResponse
    {
        $user = $request->user();
        $device = $terminal->device($request);

        abort_unless($device !== null && $terminal->canRemove($user, $device), 403);

        if (! Hash::check((string) $request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => __('That password is not right.')]);
        }

        $revokePosTerminalDevice($user, $device->property, $device);
        $request->session()->forget(['pos_terminal_locked', 'pos_terminal_property_id', 'pos_active_actor_id']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('This browser is no longer a POS terminal.')]);

        return to_route('home.redirect')->withoutCookie(PosTerminalDevice::COOKIE);
    }
}
