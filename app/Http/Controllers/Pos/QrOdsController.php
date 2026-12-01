<?php

namespace App\Http\Controllers\Pos;

use App\Features\Pos;
use App\Http\Controllers\Controller;
use App\Models\PosOutlet;
use App\Services\Pos\KitchenDisplay;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Pennant\Feature;

/**
 * Public, token-gated Order Display System (ODS) pickup board for lobby or counter TVs. No staff login required: the
 * revocable 32-character outlet token identifies the outlet. See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
class QrOdsController extends Controller
{
    public function show(string $token, KitchenDisplay $kitchenDisplay): Response
    {
        $outlet = $this->outlet($token);

        return Inertia::render('pos/ods', [
            'outlet' => ['id' => $outlet->id, 'name' => $outlet->name],
            'version' => $kitchenDisplay->outletVersion($outlet->id),
            'versionUrl' => route('qr.ods.version', ['token' => $token]),
            'board' => $kitchenDisplay->pickup($outlet),
        ]);
    }

    public function version(string $token, KitchenDisplay $kitchenDisplay): JsonResponse
    {
        $outlet = $this->outlet($token);

        return response()->json(['version' => $kitchenDisplay->outletVersion($outlet->id)]);
    }

    private function outlet(string $token): PosOutlet
    {
        $outlet = PosOutlet::query()
            ->where('ods_token', $token)
            ->where('pos_enabled', true)
            ->where('active', true)
            ->with('property')
            ->firstOrFail();

        abort_unless(Feature::for($outlet->property)->active(Pos::class), 404);

        return $outlet;
    }
}
