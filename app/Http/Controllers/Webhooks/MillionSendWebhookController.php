<?php

namespace App\Http\Controllers\Webhooks;

use App\Actions\Notifications\ApplyMailDeliveryEvent;
use App\Actions\Notifications\RecordMailTeamDeliverability;
use App\Enums\MailBounceType;
use App\Enums\MailDeliverabilityEvent;
use App\Http\Controllers\Controller;
use App\Http\Middleware\VerifyMillionSendSignature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MillionSendWebhookController extends Controller
{
    /**
     * Take a MillionSend delivery event and move the matching mail log row on, or a team-level deliverability event and
     * tell platform admins. Every event with a valid signature is
     * answered 200, including events we ignore and messages we do not know, so MillionSend does not retry them.
     * To verify: the payload fields, until a real delivery is seen.
     */
    public function __invoke(Request $request, ApplyMailDeliveryEvent $applyMailDeliveryEvent, RecordMailTeamDeliverability $recordMailTeamDeliverability): JsonResponse
    {
        $type = $request->input('type');
        $emailId = $request->input('data.email_id');
        $reason = $request->input('data.bounce.message');

        $deliverability = is_string($type) ? MailDeliverabilityEvent::tryFrom($type) : null;

        if ($deliverability !== null) {
            $data = $request->input('data');
            $recordMailTeamDeliverability($request->attributes->get(VerifyMillionSendSignature::TEAM_ATTRIBUTE), $deliverability, is_array($data) ? $data : [], (string) $request->header('webhook-id'));
        } elseif (is_string($type) && is_string($emailId)) {
            $applyMailDeliveryEvent($type, $emailId, is_string($reason) ? $reason : null, MailBounceType::fromProvider($request->input('data.bounce.type')));
        }

        return response()->json(['ok' => true]);
    }
}
