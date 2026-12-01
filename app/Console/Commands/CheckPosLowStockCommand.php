<?php

namespace App\Console\Commands;

use App\Actions\Pos\SendLowStockAlerts;
use App\Models\PosOutlet;
use Illuminate\Console\Command;

class CheckPosLowStockCommand extends Command
{
    protected $signature = 'pos:check-low-stock {--force : Ignore the per-outlet cooldown window}';

    protected $description = 'Check active POS outlets for ingredients at or below their low-stock threshold and alert inventory managers';

    public function handle(SendLowStockAlerts $sendLowStockAlerts): int
    {
        $force = (bool) $this->option('force');
        $alertedOutlets = 0;

        PosOutlet::query()
            ->where('pos_enabled', true)
            ->where('active', true)
            ->with('property')
            ->chunkById(100, function ($outlets) use ($sendLowStockAlerts, $force, &$alertedOutlets): void {
                foreach ($outlets as $outlet) {
                    if ($outlet->property === null) {
                        continue;
                    }

                    if ($sendLowStockAlerts($outlet->property, $outlet, $force) > 0) {
                        $alertedOutlets++;
                    }
                }
            });

        $this->info("Checked POS outlets; sent low-stock alerts for {$alertedOutlets} outlet(s).");

        return self::SUCCESS;
    }
}
