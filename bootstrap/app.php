<?php

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\AuthenticateKeyportDevice;
use App\Http\Middleware\BlockBackOfficeInTerminalMode;
use App\Http\Middleware\BlockDuringImpersonation;
use App\Http\Middleware\BlockOnDemo;
use App\Http\Middleware\EnsureAccountingIsActive;
use App\Http\Middleware\EnsureAiAssistantIsActive;
use App\Http\Middleware\EnsureBedsAreActive;
use App\Http\Middleware\EnsureBoatsIsActive;
use App\Http\Middleware\EnsureBookingClientReach;
use App\Http\Middleware\EnsureBookingEngineIsActive;
use App\Http\Middleware\EnsureChannelManagerIsActive;
use App\Http\Middleware\EnsureConciergeIsActive;
use App\Http\Middleware\EnsureDoorLocksAreActive;
use App\Http\Middleware\EnsureDynamicRatesAreActive;
use App\Http\Middleware\EnsureEInvoicingIsActive;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureExtraBedsAreActive;
use App\Http\Middleware\EnsureFacilitiesAreActive;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Middleware\EnsureKeyportVersion;
use App\Http\Middleware\EnsureKiosksAreActive;
use App\Http\Middleware\EnsureMarketCalendarIsActive;
use App\Http\Middleware\EnsureOnboarding;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsurePayoutsAreShown;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Middleware\EnsurePosActorCan;
use App\Http\Middleware\EnsurePosIsActive;
use App\Http\Middleware\EnsureProductAllowsPage;
use App\Http\Middleware\EnsurePropertyAccess;
use App\Http\Middleware\EnsurePropertyIsLive;
use App\Http\Middleware\EnsureTransfersAreActive;
use App\Http\Middleware\EnsureTransportationIsActive;
use App\Http\Middleware\EnsureUnitOwnerAccess;
use App\Http\Middleware\EnsureUnitOwnersAreActive;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LogoutDeactivatedUsers;
use App\Http\Middleware\ReplayIdempotentRequest;
use App\Http\Middleware\RequirePosTerminalDevice;
use App\Http\Middleware\RequireSupportTwoFactor;
use App\Http\Middleware\ResolvePosActor;
use App\Http\Middleware\TrackOnboardingActivity;
use App\Http\Middleware\TrackSignInActivity;
use App\Http\Responses\ApiError;
use App\Http\Responses\LoginResponse;
use App\Models\Property;
use App\Services\Pos\PosTerminal;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::prefix('webhooks')->name('webhooks.')->group(base_path('routes/webhooks.php'));
            Route::prefix('api')->middleware('api')->group(base_path('routes/api.php'));
            Route::prefix('api/keyport/v1')->name('keyport.')->middleware('keyport.version')->group(base_path('routes/keyport.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->redirectUsersTo(fn (Request $request): string => $request->user()?->is_admin ? route('admin.dashboard') : route('home.redirect'));

        $middleware->alias([
            'api.token' => AuthenticateApiToken::class,
            'api.booking.reach' => EnsureBookingClientReach::class,
            'api.idempotent' => ReplayIdempotentRequest::class,
            'block.impersonation' => BlockDuringImpersonation::class,
            'support.2fa' => RequireSupportTwoFactor::class,
            'beds' => EnsureBedsAreActive::class,
            'boats' => EnsureBoatsIsActive::class,
            'facilities' => EnsureFacilitiesAreActive::class,
            'ai-assistant' => EnsureAiAssistantIsActive::class,
            'transfers' => EnsureTransfersAreActive::class,
            'transportation' => EnsureTransportationIsActive::class,
            'accounting' => EnsureAccountingIsActive::class,
            'door-locks' => EnsureDoorLocksAreActive::class,
            'einvoicing' => EnsureEInvoicingIsActive::class,
            'kiosks' => EnsureKiosksAreActive::class,
            'payouts' => EnsurePayoutsAreShown::class,
            'booking-engine' => EnsureBookingEngineIsActive::class,
            'concierge' => EnsureConciergeIsActive::class,
            'channels' => EnsureChannelManagerIsActive::class,
            'pos' => EnsurePosIsActive::class,
            'pos.actor' => ResolvePosActor::class,
            'pos.can' => EnsurePosActorCan::class,
            'pos.device' => RequirePosTerminalDevice::class,
            'keyport.device' => AuthenticateKeyportDevice::class,
            'keyport.version' => EnsureKeyportVersion::class,
            'live' => EnsurePropertyIsLive::class,
            'product' => EnsureProductAllowsPage::class,
            'onboarding.activity' => TrackOnboardingActivity::class,
            'onboarding.only' => EnsureOnboarding::class,
            'portal' => EnsurePortalAccess::class,
            'market-calendar' => EnsureMarketCalendarIsActive::class,
            'dynamic-rates' => EnsureDynamicRatesAreActive::class,
            'extra-beds' => EnsureExtraBedsAreActive::class,
            'unit-owners' => EnsureUnitOwnersAreActive::class,
            'unit-owner' => EnsureUnitOwnerAccess::class,
            'property.access' => EnsurePropertyAccess::class,
            'verified' => EnsureEmailIsVerified::class,
        ]);

        $middleware->prependToPriorityList([ThrottleRequests::class, ThrottleRequestsWithRedis::class], AuthenticateApiToken::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsurePropertyAccess::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsureGroupAccess::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsurePortalAccess::class);
        $middleware->appendToPriorityList(SubstituteBindings::class, EnsureConciergeIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsurePropertyIsLive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureOnboarding::class);
        $middleware->appendToPriorityList(EnsureOnboarding::class, TrackOnboardingActivity::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureBedsAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureBoatsIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureFacilitiesAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureAiAssistantIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureTransfersAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureAccountingIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureDoorLocksAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureUnitOwnersAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureMarketCalendarIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureEInvoicingIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureKiosksAreActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureBookingEngineIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsureChannelManagerIsActive::class);
        $middleware->appendToPriorityList(EnsurePropertyAccess::class, EnsurePosIsActive::class);
        $middleware->appendToPriorityList(EnsurePosIsActive::class, ResolvePosActor::class);
        $middleware->appendToPriorityList(ResolvePosActor::class, RequirePosTerminalDevice::class);
        $middleware->appendToPriorityList(ResolvePosActor::class, EnsurePosActorCan::class);

        $middleware->web(append: [
            AuthenticateSession::class,
            LogoutDeactivatedUsers::class,
            TrackSignInActivity::class,
            EnsurePasswordChanged::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            BlockDuringImpersonation::class,
            BlockBackOfficeInTerminalMode::class,
            BlockOnDemo::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (ThrottleRequestsException $exception, Request $request) => $request->is('api/*')
            ? ApiError::response('rate_limited', __('Too many requests. Wait a moment and try again.'), 429, $exception->getHeaders())
            : null);

        $exceptions->render(fn (ValidationException $exception, Request $request) => $request->is('api/booking/*', 'api/pos/*', 'api/ai/*')
            ? ApiError::response('invalid_fields', $exception->getMessage(), $exception->status, details: ['fields' => $exception->errors()])
            : null);

        $exceptions->render(fn (Throwable $exception, Request $request) => $request->is('api/*') && ! $exception instanceof HttpExceptionInterface && ! $exception instanceof ValidationException
            ? ApiError::response('server_error', __('Something went wrong. Please see the front desk.'), 500)
            : null);

        Inertia::handleExceptionsUsing(function (ExceptionResponse $exception): ?Response {
            $request = $exception->request;
            $status = $exception->statusCode();

            if ($request->is('api/*') || $request->expectsJson()
                || ! in_array($status, [403, 404, 419, 500, 503], true)
                || ($status === 500 && app()->environment('local'))) {
                return null;
            }

            $lockedPage = $status === 403 && $exception->exception->getMessage() === 'terminal_mode_locked';

            // A stale intended URL (an expired link, another user's page) refused right after sign-in: go home instead.
            if (! $lockedPage && in_array($status, [403, 404], true) && $request->isMethod('GET') && $request->hasSession()
                && $request->session()->get(LoginResponse::LANDING_SESSION_KEY) === $request->fullUrl()) {
                Inertia::flash('toast', ['type' => 'info', 'message' => __('You cannot open that page, so we opened your home page.')]);

                return redirect()->route('home.redirect');
            }

            $recoveryUrl = route('home.redirect', absolute: false);
            $referrer = $request->headers->get('referer');
            $parts = $referrer === null ? false : parse_url($referrer);

            if (is_array($parts) && isset($parts['scheme'], $parts['host'])
                && strtolower($parts['scheme']) === $request->getScheme()
                && strtolower($parts['host']) === $request->getHost()
                && ($parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80)) === $request->getPort()
                && ! str_contains($referrer, '\\')
                && preg_match('/[\x00-\x20\x7f]/', $referrer) === 0) {
                $path = $parts['path'] ?? '/';

                if (str_starts_with($path, '/') && ! str_starts_with($path, '//')) {
                    $recoveryUrl = $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
                }
            }

            if ($status === 503 && $request->isMethod('GET')) {
                $recoveryUrl = $request->fullUrl();
            }

            $concierge = $request->is('stay/*', 'c/*');

            if ($concierge) {
                $recoveryPath = rawurldecode((string) parse_url($recoveryUrl, PHP_URL_PATH));

                // Guest recovery stays within concierge routes, including after an unknown or expired link.
                if ((! str_starts_with($recoveryPath, '/stay/') && ! str_starts_with($recoveryPath, '/c/'))
                    || str_contains($recoveryPath, '\\')
                    || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x20\x7f]~', $recoveryPath) === 1
                    || ($status !== 503 && $recoveryPath === $request->getPathInfo())) {
                    $recoveryUrl = null;
                }
            }

            $appearance = $request->cookie('appearance');
            View::share('appearance', in_array($appearance, ['light', 'dark', 'system'], true) ? $appearance : 'system');
            Inertia::flushShared();

            $props = ['status' => $status, 'recoveryUrl' => $recoveryUrl];

            $component = $concierge ? 'concierge/error' : 'errors';

            // Any refusal on a locked browser (back office, unregistered till, PIN actor without permission) needs a way out.
            if ($status === 403 && app(PosTerminal::class)->isLocked($request)) {
                // `/`, `/dashboard` and `/account/*` carry no property, so fall back to the signed-in user's own.
                $property = $request->route('property') ?? $request->user()?->property;

                if ($property instanceof Property) {
                    $props['leaveTerminalUrl'] = route('pos.index', ['property' => $property], absolute: false);
                }
            }

            // A back office page refused only because this browser is a till or in Terminal Mode: not a permission
            // problem, so it gets its own page.
            if ($lockedPage) {
                $component = 'terminal-locked';
                $props = [...$props, ...app(PosTerminal::class)->lockedPageProps($request)];
            }

            $response = $exception->rootView('app')->render($component, $props)->toResponse($request);

            $headers = $exception->response->headers->all();
            unset($headers['content-type'], $headers['content-length']);
            $response->headers->add($headers);
            $response->setVary('X-Inertia', replace: false);

            return $response;
        });
    })->create();
