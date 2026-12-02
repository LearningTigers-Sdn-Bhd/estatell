<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
{
    /**
     * Flashed for one request: the intended URL sign-in sends the user to. A 403 or 404 on that URL sends the user
     * home instead of an error page (see bootstrap/app.php and docs/01-platform/01-platform-admins.md).
     */
    public const string LANDING_SESSION_KEY = 'login.landing';

    /**
     * Send users to the home for their account kind, unless an intended URL was stored.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        $intended = $request->session()->get('url.intended');

        if (is_string($intended)) {
            $request->session()->flash(self::LANDING_SESSION_KEY, $intended);
        }

        if ($request->wantsJson()) {
            return $this->jsonResponse();
        }

        $user = $request->user();
        $home = match (true) {
            $user?->is_admin === true => route('admin.dashboard'),
            $user?->partner_id !== null => route('partner.properties.index'),
            $user?->is_company_user === true => route('portal.index'),
            $user?->is_unit_owner === true => route('owner.index'),
            default => Fortify::redirects('login'),
        };

        return redirect()->intended($home);
    }

    protected function jsonResponse(): JsonResponse
    {
        return response()->json(['two_factor' => false]);
    }
}
