<?php

namespace App\Actions\AiAssistant;

use App\Actions\Notifications\NotifyConnectionProblem;
use App\Enums\AiKeyStatus;
use App\Enums\NotificationType;
use App\Models\Property;

/**
 * OpenAI refused the hotel's key during a chat. Until the hotel tests the key again, turns make no model call and the
 * guest gets the handover message, and staff who manage settings get `AiKeyFailing`. Returns false, writing and sending
 * nothing, when the key is already Failing.
 * See docs/35-ai-assistant/01-overview.md#api-key.
 */
class MarkAiKeyFailing
{
    public function __construct(private NotifyConnectionProblem $notify) {}

    public function __invoke(Property $property): bool
    {
        $settings = $property->loadMissing('settings')->settings;

        if ($settings === null || $settings->ai_key_status === AiKeyStatus::Failing) {
            return false;
        }

        $settings->forceFill(['ai_key_status' => AiKeyStatus::Failing, 'ai_key_checked_at' => now()])->save();

        ($this->notify)(
            $property,
            NotificationType::AiKeyFailing,
            __('AI key stopped working'),
            __('OpenAI refused the key. Guests are handed to staff until you test the key again.'),
            route('settings.ai-assistant.index', ['property' => $property->code]),
        );

        return true;
    }
}
