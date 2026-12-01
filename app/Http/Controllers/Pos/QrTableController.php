<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\ApplyPosPromoCode;
use App\Actions\Pos\PlaceQrOrder;
use App\Data\Property\CurrencyData;
use App\Enums\PosDiningKind;
use App\Enums\PosOperationMode;
use App\Enums\PosQrSessionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pos\ApplyPosPromoCodeRequest;
use App\Http\Requests\Pos\PlaceQrOrderRequest;
use App\Models\PosOrder;
use App\Models\PosQrSession;
use App\Services\Pos\OutletMenuSnapshot;
use App\Services\Pos\PosRefusalMessages;
use App\Services\Pos\QrCheckSummary;
use App\Services\Pos\QrMenu;
use App\Services\Pos\QrSessionState;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The guest's table menu, opened from the table QR. No login: the token is the table. The menu is shown only while the token
 * is live. Guests can also view their open check, apply a promo code, and pay online (Pay-at-Table).
 * See docs/34-native-pos/06-kitchen-kds-and-qr.md.
 */
class QrTableController extends Controller
{
    public function show(string $token, OutletMenuSnapshot $menu, QrMenu $qrMenu, QrSessionState $state, QrCheckSummary $checkSummary): Response
    {
        $session = $this->session($token);
        $status = $state($session);
        $outlet = $session->outlet;
        $payFirst = $outlet->operation_mode === PosOperationMode::PayFirst;
        $openCheck = $status === QrSessionState::ACTIVE ? $checkSummary->forSession($session) : null;
        $showMenu = $status === QrSessionState::ACTIVE && ($openCheck === null || (! $payFirst && ! $openCheck['awaitingPayment']));
        // QR table orders are Dine-In checks, so the guest sees the total with that option's service charge.
        $dineIn = $outlet->diningOptions()->where('kind', PosDiningKind::DineIn->value)->where('active', true)->first();

        return Inertia::render('qr/table', [
            'token' => $token,
            'status' => $status === QrSessionState::REVOKED && $checkSummary->hasSettledPayment($session) ? 'paid' : $status,
            'property' => $session->property->name,
            'logoUrl' => QrLogoController::urlFor($session),
            'outlet' => $outlet->name,
            'table' => $session->table->code,
            'currency' => CurrencyData::forProperty($session->property),
            'allowRemark' => $outlet->allow_qr_customer_remark,
            'serviceChargeRate' => $dineIn?->apply_service_charge ? (string) $dineIn->service_charge_rate : null,
            'payFirst' => $payFirst,
            'showMenu' => $showMenu,
            'categories' => $showMenu ? $qrMenu($menu($outlet)['categories']) : [],
            'openCheck' => $openCheck,
        ]);
    }

    public function orders(PlaceQrOrderRequest $request, string $token, PlaceQrOrder $placeQrOrder): RedirectResponse
    {
        $session = $this->session($token);
        $result = $placeQrOrder($session, null, $request->cartLines(), (bool) $session->outlet->allow_qr_customer_remark);

        if ($result->isRefused()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => PosRefusalMessages::message((string) $result->refusal)]);
        } elseif ($result->model instanceof PosOrder && $result->model->pay_first_qr_session_id !== null) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Order placed. Complete payment to send it to the kitchen.')]);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => $session->outlet->qr_auto_accept ? __('Your order was sent to the kitchen.') : __('Your order was sent to the cashier.')]);
        }

        return to_route('qr.table.show', ['token' => $token]);
    }

    public function promo(ApplyPosPromoCodeRequest $request, string $token, QrCheckSummary $checkSummary, ApplyPosPromoCode $applyPromoCode): RedirectResponse
    {
        $session = $this->session($token);
        $order = $checkSummary->openOrderFor($session);

        if ($order === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => PosRefusalMessages::message('order_invalid')]);

            return to_route('qr.table.show', ['token' => $token]);
        }

        $code = $request->validated('code');
        $result = $applyPromoCode($session->property, $order, is_string($code) ? $code : null);

        Inertia::flash('toast', $result->isRefused()
            ? ['type' => 'error', 'message' => PosRefusalMessages::message((string) $result->refusal)]
            : ['type' => 'success', 'message' => $code !== null && trim((string) $code) !== '' ? __('Promo code applied.') : __('Promo code removed.')]);

        return to_route('qr.table.show', ['token' => $token]);
    }

    private function session(string $token): PosQrSession
    {
        return PosQrSession::query()
            ->where('token', $token)
            ->where('kind', PosQrSessionKind::Table->value)
            ->with(['property.settings', 'outlet', 'table'])
            ->firstOrFail();
    }
}
