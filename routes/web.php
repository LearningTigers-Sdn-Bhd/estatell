<?php

use App\Http\Controllers\Auth\DeviceVerificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Guests\MykadReaderDownloadController;
use App\Http\Controllers\HomeRedirectController;
use App\Http\Controllers\Landing\AudiencePageController;
use App\Http\Controllers\Landing\BlogController;
use App\Http\Controllers\Landing\ContactController;
use App\Http\Controllers\Landing\SearchEngineController;
use App\Http\Controllers\Landing\ServicePageController;
use App\Http\Controllers\Platform\CommandSearchController;
use App\Http\Controllers\Platform\DocsAuthController;
use App\Http\Controllers\Platform\ImpersonationController;
use App\Http\Controllers\Platform\ViewAsController;
use App\Http\Controllers\Pos\RemoveThisTerminalController;
use App\Http\Controllers\Property\PropertyLogoController;
use App\Http\Middleware\EnsureGroupAccess;
use App\Http\Middleware\EnsurePropertyAccess;
use App\Services\Landing\AudiencePages;
use App\Services\Landing\ServicePages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

Route::inertia('/', 'landing')->name('home');
Route::inertia('terms-and-conditions', 'legal/terms')->name('terms');
Route::inertia('privacy-policy', 'legal/privacy')->name('privacy');
Route::get('contact', [ContactController::class, 'show'])->name('contact');
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

// One public page per service. The slugs come from resources/js/components/landing/services.json, the same file the pages render.
Route::get('services/{slug}', [ServicePageController::class, 'show'])->whereIn('slug', ServicePages::slugs())->name('services.show');
// One public page per kind of property Estatell is built for. The slugs come from resources/js/components/landing/audiences.json.
Route::get('for/{slug}', [AudiencePageController::class, 'show'])->whereIn('slug', AudiencePages::slugs())->name('for.show');
// The /for/ pages first went live without the -pms ending. Keep the old URLs, which search engines know, as 301 redirects.
foreach (['boutique-hotels', 'hostels', 'capsule-hotels', 'lodges', 'budget-hotels'] as $oldSlug) {
    Route::permanentRedirect("for/{$oldSlug}", "/for/{$oldSlug}-pms");
}
// The public blog. Admins write the posts at /admin/blog. See docs/01-platform/11-blog.md.
Route::get('blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('blog/category/{slug}', [BlogController::class, 'category'])->where('slug', '[a-z0-9-]+')->name('blog.category');
Route::get('blog/{slug}', [BlogController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('blog.show');
Route::get('robots.txt', [SearchEngineController::class, 'robots'])->name('robots');
Route::get('sitemap.xml', [SearchEngineController::class, 'sitemap'])->name('sitemap');
Route::get('llms.txt', [SearchEngineController::class, 'llms'])->name('llms');
Route::get('downloads/mykad-reader/{platform}', MykadReaderDownloadController::class)->whereIn('platform', ['windows', 'mac'])->name('mykad-reader.download');

Route::get('_preview/errors/{status}', function (Request $request, int $status): Response {
    abort_unless(app()->environment('local'), 404);

    Inertia::flushShared();

    return Inertia::render('errors', [
        'status' => $status,
        'recoveryUrl' => $status === 503 ? $request->fullUrl() : route('home.redirect', absolute: false),
    ])->toResponse($request)->setStatusCode($status);
})->whereIn('status', ['403', '404', '419', '500', '503'])->name('errors.preview');

// After the password, a new device waits here for the emailed code. See docs/01-platform/09-new-device-check.md.
Route::prefix('login/verify-device')->name('login.otp.')->middleware('guest')->group(function () {
    Route::get('/', [DeviceVerificationController::class, 'show'])->name('show');
    Route::post('/', [DeviceVerificationController::class, 'store'])->middleware('throttle:login-otp')->name('store');
    Route::post('resend', [DeviceVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('resend');
});

Route::get('dashboard', HomeRedirectController::class)->middleware('auth')->name('home.redirect');

Route::middleware('auth')->group(function () {
    Route::get('docs/auth', DocsAuthController::class)->name('docs.auth');
    Route::get('command-search', CommandSearchController::class)->middleware(['verified', 'throttle:120,1'])->name('command-search');
    Route::get('view-as/{property:code}', [ViewAsController::class, 'show'])->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->name('view-as.show');
    Route::post('view-as/{property:code}', [ViewAsController::class, 'store'])->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->middleware('support.2fa')->name('view-as.store');
    Route::delete('terminal-device', RemoveThisTerminalController::class)->middleware(['throttle:6,1', 'block.impersonation'])->name('terminal-device.destroy');
    Route::post('impersonation/stop', [ImpersonationController::class, 'stop'])->name('impersonation.stop');
});

Route::prefix('p/{property:code}')->where(['property' => '[A-Za-z]{2}[0-9]{4,}'])->middleware([EnsurePropertyAccess::class, 'verified'])->group(function () {
    Route::inertia('suspended', 'property/suspended')->name('property.suspended');

    Route::middleware(['onboarding.only', 'onboarding.activity'])->group(function () {
        require __DIR__.'/onboarding.php';
    });

    Route::middleware(['live', 'product'])->group(function () {
        Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');
        Route::get('dashboard/reservations/{reservation}', [DashboardController::class, 'reservation'])->scopeBindings()->middleware('can:reservations.view')->name('dashboard.reservation');
        Route::get('logo', [PropertyLogoController::class, 'show'])->name('property.logo');

        require __DIR__.'/ai-chats.php';
        require __DIR__.'/activities.php';
        require __DIR__.'/boats.php';
        require __DIR__.'/channel-manager.php';
        require __DIR__.'/events.php';
        require __DIR__.'/facilities.php';
        require __DIR__.'/night-audit.php';
        require __DIR__.'/rates.php';
        require __DIR__.'/settings.php';
        require __DIR__.'/transfers.php';
        require __DIR__.'/finance.php';
        require __DIR__.'/owner-statements.php';
        require __DIR__.'/front-desk.php';
        require __DIR__.'/guest-requests.php';
        require __DIR__.'/guests.php';
        require __DIR__.'/housekeeping.php';
        require __DIR__.'/registration.php';
        require __DIR__.'/reports.php';
        require __DIR__.'/pos.php';
        require __DIR__.'/reservations.php';
        require __DIR__.'/unit-owners.php';
    });
});

Route::prefix('g/{propertyGroup}')->whereNumber('propertyGroup')->name('group.')->middleware(['auth', EnsureGroupAccess::class, 'verified'])->group(function () {
    require __DIR__.'/group.php';
});

require __DIR__.'/account.php';
require __DIR__.'/staff.php';
require __DIR__.'/admin.php';
require __DIR__.'/partner.php';
require __DIR__.'/portal.php';
require __DIR__.'/owner.php';
require __DIR__.'/guest.php';
require __DIR__.'/concierge.php';
require __DIR__.'/receipt.php';
require __DIR__.'/qr.php';
