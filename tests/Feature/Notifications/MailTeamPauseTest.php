<?php

use App\Enums\MailTeam;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\Platform\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

function pauseMailTeam(MailTeam $team): void
{
    PlatformSetting::query()->whereKey(1)->update([$team->pausedColumn() => now()->subHour()]);
    Cache::forget(PlatformSettings::CACHE_KEY);
}

it('shows admins the paused teams on every admin page', function () {
    pauseMailTeam(MailTeam::Guests);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('mailPauses', 1)
            ->where('mailPauses.0.team', 'guests')
            ->where('mailPauses.0.label', 'Guest mail'));
});

it('sends staff no pauses', function () {
    pauseMailTeam(MailTeam::Guests);
    $staff = User::factory()->create();

    $this->actingAs($staff)
        ->get(route('account.profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('mailPauses', null));
});

it('lets an admin clear a pause and logs it', function () {
    pauseMailTeam(MailTeam::Guests);
    pauseMailTeam(MailTeam::App);
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->delete(route('admin.mail-teams.pause.destroy', 'guests'))
        ->assertRedirect()
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Guest mail pause cleared.']);

    expect(app(PlatformSettings::class)->current())
        ->guest_mail_paused_at->toBeNull()
        ->app_mail_paused_at->not->toBeNull()
        ->and(Activity::query()->where('description', 'Mail team pause cleared')->where('causer_id', $admin->id)->count())->toBe(1);
});

it('refuses to clear a team that is not paused', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->delete(route('admin.mail-teams.pause.destroy', 'app'))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'App mail is not paused.']);

    expect(Activity::query()->where('description', 'Mail team pause cleared')->exists())->toBeFalse();
});

it('gives staff a 404 when they try to clear a pause', function () {
    pauseMailTeam(MailTeam::Guests);

    $this->actingAs(User::factory()->create())
        ->delete(route('admin.mail-teams.pause.destroy', 'guests'))
        ->assertNotFound();

    expect(app(PlatformSettings::class)->current()->guest_mail_paused_at)->not->toBeNull();
});
