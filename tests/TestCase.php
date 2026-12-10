<?php

namespace Tests;

use App\Services\Guests\MailDomainLookup;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Render pages without the built frontend files, so the suite needs no `npm run build`. Browser tests turn it off.
     */
    protected bool $fakesVite = true;

    /**
     * Freeze the clock so tests with fixed dates (arrivals on 2026-10-20 and so on) do not depend on the real
     * date. A test that needs another moment travels there itself.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if ($this->fakesVite) {
            $this->withoutVite();
        }

        $this->travelTo(CarbonImmutable::parse('2026-10-14 12:00', 'UTC'));

        // Guest emails check the address's domain before sending. Every domain takes mail here, so no test asks DNS.
        $this->app->instance(MailDomainLookup::class, new class extends MailDomainLookup
        {
            protected function lookup(string $domain): bool
            {
                return true;
            }
        });
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
