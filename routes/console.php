<?php

use App\Actions\Account\PruneSignInEvents;
use App\Actions\AiAssistant\CloseQuietAiThreads;
use App\Actions\AiAssistant\PurgeAiMessageText;
use App\Actions\ApiAccess\PruneIdempotencyKeys;
use App\Actions\BookingEngine\ExpireBookingHolds;
use App\Actions\BookingEngine\PurgeBookingHoldGuestDetails;
use App\Actions\Channels\PurgeChannelMessageText;
use App\Actions\Commissions\ChargeChannelManagerOnly;
use App\Actions\Commissions\GenerateDraftVouchers;
use App\Actions\Commissions\RecordDueCommissions;
use App\Actions\Guests\PurgeExpiredIdentityScans;
use App\Actions\Notifications\PruneMailEvents;
use App\Actions\Notifications\PruneNotifications;
use App\Actions\Payments\ResendWaitingOnlineRefunds;
use App\Actions\Webhooks\PruneWebhookDeliveries;
use App\Jobs\ExpireDoorCredentials;
use App\Jobs\MonthlyConsolidationJob;
use App\Jobs\ReleaseExpiredKioskHolds;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('db:create-test', function () {
    $phpunit = simplexml_load_file(base_path('phpunit.xml'));

    if ($phpunit === false) {
        $this->error('Could not read phpunit.xml');

        return 1;
    }

    $database = (string) ($phpunit->xpath('//env[@name="DB_DATABASE"]')[0]['value'] ?? '');

    if (! preg_match('/^[a-z0-9_]+$/', $database)) {
        $this->error("Invalid DB_DATABASE in phpunit.xml: [{$database}]");

        return 1;
    }

    config(['database.connections.pgsql_maintenance' => [
        ...config('database.connections.pgsql'),
        'url' => null,
        'database' => 'postgres',
    ]]);
    $connection = DB::connection('pgsql_maintenance');

    if ($connection->scalar('select 1 from pg_database where datname = ?', [$database])) {
        $this->info("Test database [{$database}] already exists.");

        return 0;
    }

    $connection->statement("create database \"{$database}\"");
    $this->info("Created test database [{$database}].");

    return 0;
})->purpose('Create the test database named in phpunit.xml if it does not exist');

// The demo has no Redis, so it runs no Horizon (docs/deployment/demo_environment.md).
Schedule::command('horizon:snapshot')->everyFiveMinutes()->skip(fn (): bool => app()->environment('demo'));

Schedule::call(fn (): int => app(PurgeExpiredIdentityScans::class)())->name('purge-expired-identity-scans')->dailyAt('03:30')->onOneServer();

Schedule::call(fn (): int => app(PruneMailEvents::class)())->name('prune-mail-events')->dailyAt('03:45')->onOneServer();

Schedule::call(fn (): int => app(PruneNotifications::class)())->name('prune-notifications')->dailyAt('04:00')->onOneServer();

Schedule::call(fn (): int => app(PruneSignInEvents::class)())->name('prune-sign-in-events')->dailyAt('03:40')->onOneServer();

Schedule::call(fn (): int => app(PruneIdempotencyKeys::class)())->name('prune-api-idempotency-keys')->hourly()->onOneServer();

Schedule::call(fn (): int => app(ExpireBookingHolds::class)())->name('expire-booking-holds')->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::call(fn (): int => app(ResendWaitingOnlineRefunds::class)())->name('resend-waiting-online-refunds')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

Schedule::call(fn (): int => app(PurgeBookingHoldGuestDetails::class)())->name('purge-booking-hold-guest-details')->dailyAt('03:50')->onOneServer();

Schedule::call(fn (): int => app(PruneWebhookDeliveries::class)())->name('prune-webhook-deliveries')->dailyAt('03:55')->onOneServer();

Schedule::call(fn (): int => app(PurgeAiMessageText::class)())->name('purge-ai-message-text')->dailyAt('03:35')->onOneServer();

Schedule::call(fn (): int => app(CloseQuietAiThreads::class)())->name('close-quiet-ai-threads')->dailyAt('03:25')->onOneServer();

Schedule::call(fn (): int => app(RecordDueCommissions::class)())->name('record-due-commissions')->hourly()->withoutOverlapping()->onOneServer();
// Channel Manager only: last month's plan fee and booking shares, on the 1st (docs/30-commission-fees/07-channel-manager-only-price.md).
Schedule::call(fn (): int => app(ChargeChannelManagerOnly::class)(today('Asia/Kuala_Lumpur')->subMonthNoOverflow()->toImmutable(), today('Asia/Kuala_Lumpur')->toImmutable()))
    ->name('charge-channel-manager-only')->monthlyOn(1, '01:30')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();

Schedule::call(fn (): int => app(GenerateDraftVouchers::class)())->name('generate-draft-vouchers')->monthlyOn(16, '06:00')->timezone('Asia/Kuala_Lumpur')->onOneServer();

Schedule::command('night-audit:dispatch-scheduled')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

Schedule::command('onboarding:send-reminders')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('agent-payments:send-reminders')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

Schedule::command('guest-emails:send-reminders')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();

Schedule::command('guest-emails:check-health')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('channels:full-sync')->dailyAt('03:00')->timezone('Asia/Kuala_Lumpur')->onOneServer();
Schedule::command('channels:pull-revisions')->everyFiveMinutes()->onOneServer()->runInBackground();
Schedule::command('channels:sync-messages')->everyFiveMinutes()->onOneServer()->runInBackground();
Schedule::command('channels:sync-messages --reviews')->hourlyAt(20)->onOneServer()->runInBackground();
Schedule::call(fn (): int => app(PurgeChannelMessageText::class)())->name('purge-channel-message-text')->dailyAt('03:40')->onOneServer();
Schedule::command('channels:check-connections')->dailyAt('09:00')->timezone('Asia/Kuala_Lumpur')->onOneServer()->runInBackground();
Schedule::job(new MonthlyConsolidationJob)->monthlyOn(1, '04:00')->timezone('Asia/Kuala_Lumpur')->onOneServer();
Schedule::job(new ReleaseExpiredKioskHolds)->everyMinute()->onOneServer();

Schedule::job(new ExpireDoorCredentials)->everyFiveMinutes()->onOneServer();

Schedule::command('market-calendar:sync')->dailyAt('05:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();
Schedule::command('market-calendar:send-reminders')->dailyAt('09:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();

Schedule::command('pos:check-low-stock')->dailyAt('07:00')->timezone('Asia/Kuala_Lumpur')->withoutOverlapping()->onOneServer();
