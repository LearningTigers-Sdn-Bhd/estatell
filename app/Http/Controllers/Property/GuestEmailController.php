<?php

namespace App\Http\Controllers\Property;

use App\Actions\Notifications\ResetGuestEmail;
use App\Actions\Notifications\SaveGuestEmail;
use App\Actions\Notifications\ToggleGuestEmailReminder;
use App\Actions\Notifications\UpdateGuestEmailSender;
use App\Data\Notifications\GuestEmailSenderSettingsData;
use App\Enums\GuestEmail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\GuestEmailPreviewRequest;
use App\Http\Requests\Notifications\GuestEmailReminderRequest;
use App\Http\Requests\Notifications\GuestEmailRequest;
use App\Http\Requests\Notifications\GuestEmailSenderRequest;
use App\Models\Property;
use App\Services\Notifications\GuestEmailPreview;
use App\Services\Notifications\GuestEmailSender;
use App\Services\Notifications\GuestEmailText;
use App\Services\Notifications\SendingHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Settings › Emails: a list of the emails the property sends to guests, and one editor page per email with a preview
 * rendered from the real mail template. The General tab sets who the emails come from. See
 * docs/04-notifications/04-guest-emails.md and docs/38-guest-emails/06-sending.md.
 */
class GuestEmailController extends Controller
{
    /**
     * The emails the property sends, grouped by the module that sends them. Each row opens its editor; a reminder row
     * also has its on/off switch. Sending health shows in the rail. With no email to edit, the General tab opens instead.
     */
    public function index(Property $property, GuestEmailText $text, SendingHealth $health): Response|RedirectResponse
    {
        $emails = $text->available($property);
        if ($emails === []) {
            return to_route('settings.emails.general', $property->code);
        }

        $property->load('emailSetting');

        return Inertia::render('settings/emails/index', [
            'emails' => array_map(fn (GuestEmail $email): array => [
                'value' => $email->value,
                'label' => $email->label(),
                'module' => $email->module(),
                'sent_when' => $email->sentWhen(),
                'customised' => $text->for($property, $email)['customised'],
                'reminder_enabled' => match ($email) {
                    GuestEmail::PaymentReminder => $property->emailSetting->payment_reminder_enabled ?? true,
                    GuestEmail::PreArrival => $property->emailSetting->pre_arrival_enabled ?? true,
                    default => null,
                },
            ], $emails),
            'health' => $health->for($property),
        ]);
    }

    /**
     * The General tab: who guest emails come from and where replies go, and how the emails did over the last 7 days.
     */
    public function general(Property $property, GuestEmailText $text, GuestEmailSender $sender, SendingHealth $health): Response
    {
        $property->load('emailSetting');

        return Inertia::render('settings/emails/general', [
            'sender' => GuestEmailSenderSettingsData::forProperty($property, $sender->for($property)),
            'hasEmailsTab' => $text->available($property) !== [],
            'health' => $health->for($property),
        ]);
    }

    public function updateSender(GuestEmailSenderRequest $request, Property $property, UpdateGuestEmailSender $update): RedirectResponse
    {
        $update($request->user(), $property, $request->validated('sender_name'), $request->validated('reply_to'));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sender saved.')]);

        return back();
    }

    public function updateReminder(GuestEmailReminderRequest $request, Property $property, GuestEmail $email, ToggleGuestEmailReminder $toggle): RedirectResponse
    {
        abort_unless($email->isReminder(), 404);

        $enabled = $request->boolean('enabled');
        $toggle($request->user(), $property, $email, $enabled);
        Inertia::flash('toast', ['type' => 'success', 'message' => $enabled
            ? __(':email turned on.', ['email' => $email->label()])
            : __(':email turned off.', ['email' => $email->label()])]);

        return back();
    }

    public function edit(Property $property, GuestEmail $email, GuestEmailText $text, GuestEmailPreview $preview): Response
    {
        abort_unless(in_array($email, $text->available($property), true), 404);

        $current = $text->for($property, $email);

        return Inertia::render('settings/emails/edit', [
            'email' => [
                'value' => $email->value,
                'label' => $email->label(),
                'module' => $email->module(),
                'description' => $email->description(),
                'placeholders' => $email->placeholders(),
                ...$current,
            ],
            'preview' => $preview->example($property, $email, $current['subject'], $current['body']),
        ]);
    }

    /**
     * The email as the guest gets it, with the wording being edited and example details. Unknown placeholders are
     * left out of the preview; saving refuses them.
     */
    public function preview(GuestEmailPreviewRequest $request, Property $property, GuestEmail $email, GuestEmailText $text, GuestEmailPreview $preview): JsonResponse
    {
        abort_unless(in_array($email, $text->available($property), true), 404);

        return response()->json($preview->example($property, $email, $request->string('subject')->toString(), $request->string('body')->toString()));
    }

    public function update(GuestEmailRequest $request, Property $property, GuestEmail $email, GuestEmailText $text, SaveGuestEmail $save): RedirectResponse
    {
        abort_unless(in_array($email, $text->available($property), true), 404);

        $save($request->user(), $property, $email, $request->string('subject')->trim()->toString(), $request->string('body')->trim()->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':email saved.', ['email' => $email->label()])]);

        return back();
    }

    public function reset(Request $request, Property $property, GuestEmail $email, GuestEmailText $text, ResetGuestEmail $reset): RedirectResponse
    {
        abort_unless(in_array($email, $text->available($property), true), 404);

        $reset($request->user(), $property, $email);
        Inertia::flash('toast', ['type' => 'success', 'message' => __(':email is back to the default text.', ['email' => $email->label()])]);

        return back();
    }
}
