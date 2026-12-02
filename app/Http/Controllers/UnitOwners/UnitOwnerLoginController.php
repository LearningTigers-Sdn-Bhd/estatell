<?php

namespace App\Http\Controllers\UnitOwners;

use App\Actions\UnitOwners\ResendUnitOwnerLinkInvitation;
use App\Actions\UnitOwners\ResetUnitOwnerTemporaryPassword;
use App\Data\Staff\TemporaryPasswordMessageData;
use App\Data\Staff\TemporaryPasswordSlipData;
use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\UnitOwner;
use App\Services\Staff\TemporaryPasswordMessage;
use App\Services\UnitOwners\UnitOwnerLoginCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UnitOwnerLoginController extends Controller
{
    public function resend(Request $request, Property $property, UnitOwner $unitOwner, ResendUnitOwnerLinkInvitation $resend): RedirectResponse
    {
        Inertia::flash('toast', $resend($request->user(), $unitOwner)
            ? ['type' => 'success', 'message' => __('Invitation sent again.')]
            : ['type' => 'error', 'message' => __('There is no invitation to resend now. Wait five minutes before resending.')]);

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function reset(Request $request, Property $property, UnitOwner $unitOwner, ResetUnitOwnerTemporaryPassword $resetPassword): RedirectResponse
    {
        if ($resetPassword($request->user(), $unitOwner)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('New temp password made. Use Copy message to share it.')]);
            $request->session()->put('new_unit_owner_login', [
                'link_id' => $unitOwner->openLink()->value('id'),
                'staff_id' => $request->user()->id,
                'expires_at' => now()->addMinutes(5)->getTimestamp(),
            ]);
        } else {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('The temp password cannot be reset. The login already has its own password, or it also works at another property.')]);
        }

        return to_route('settings.unit-owners.index', ['property' => $property]);
    }

    public function message(Request $request, Property $property, UnitOwner $unitOwner, UnitOwnerLoginCheck $check, TemporaryPasswordMessage $message): JsonResponse
    {
        $link = $unitOwner->openLink()->where('property_id', $property->id)->with('user')->first();

        $recentLinkId = $check->recentLinkId($request->session()->get('new_unit_owner_login'), $request->user());

        if ($unitOwner->archived_at !== null || $link === null || ! $check->canCopyMessage($link, $recentLinkId)) {
            return response()->json(new TemporaryPasswordMessageData('', 0, 1), headers: ['Cache-Control' => 'no-store, private']);
        }

        $user = $link->user;
        $slip = new TemporaryPasswordSlipData(
            property: $property->name,
            name: $unitOwner->name,
            email: $user->email,
            role: null,
            temporaryPassword: (string) $user->temporary_password,
            expiresOn: (string) $user->temporary_password_expires_at?->setTimezone($property->settings->time_zone ?? config('app.timezone'))->format('j M Y'),
            loginUrl: route('login'),
        );

        return response()->json(
            new TemporaryPasswordMessageData($message->for(collect([$slip])), 1, 0),
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
