<?php

use App\Data\Property\PrintLookData;
use App\Enums\DefaultRoleEnum;
use App\Enums\Locale;
use App\Enums\PolicyScope;
use App\Enums\SystemTransactionCode;
use App\Enums\TermsDocumentKind;
use App\Models\Company;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\ReservationConfirmationLetter;
use App\Models\RoomRevenuePolicy;
use App\Models\TermsDocument;
use App\Models\User;
use App\Services\Reservations\ConfirmationLetterSheet;
use App\Services\Reservations\ReservationActivityLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;

require_once __DIR__.'/../Support/ConfirmationLetterSetup.php';

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
});

/** @param  array<string, mixed>  $data */
function cleSave(array $setup, array $data = []): TestResponse
{
    return test()->actingAs($setup['user'])->put(
        route('reservations.confirmation-letter.update', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]),
        ['locale' => 'en', 'body' => "Hello {{guest_name}},\n\n{{booking_details}}\n\nSee you soon.", 'show_recipient' => true, 'show_prices' => true, 'show_cancellation_policy' => true, 'show_payment_details' => true, ...$data],
    );
}

function cleTemplateUrl(array $setup): string
{
    return route('reservations.confirmation-letter.template.store', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);
}

test('saving keeps one row per language, remembers the source letter and updates it after', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);

    cleSave($setup)->assertRedirect()->assertSessionHasNoErrors();
    cleSave($setup, ['body' => 'Second try. {{reference}}', 'show_prices' => false]);
    cleSave($setup, ['locale' => 'ms', 'body' => 'Salam {{guest_name}}.']);

    $rows = ReservationConfirmationLetter::query()->where('reservation_id', $setup['reservation']->id)->orderBy('locale')->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->locale)->toBe(Locale::English)
        ->and($rows[0]->body)->toBe('Second try. {{reference}}')
        ->and($rows[0]->show_prices)->toBeFalse()
        ->and($rows[0]->terms_document_id)->toBe($setup['letter']->id)
        ->and($rows[0]->property_id)->toBe($setup['property']->id)
        ->and($rows[0]->updated_by)->toBe($setup['user']->id)
        ->and($rows[1]->locale)->toBe(Locale::Malay);
});

test('the letter prints the edited text and honours both switches', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);
    $setup['property']->printSetting->forceFill(['bank_details' => 'Pay by transfer.'])->save();
    $setup['property']->confirmationLetterBlocks()->update(['visible' => true]);

    cleSave($setup, ['show_prices' => false, 'show_payment_details' => false]);
    $document = clDocument($setup);

    expect($document->textBefore)->toContain('Hello Tan Wei Ming,')
        ->and($document->textAfter)->toContain('See you soon.')
        ->and(array_keys(clRows($document)))->not->toContain('Total', 'Deposit paid', 'Balance due')
        ->and(clRows($document)['Rate plan'])->toBe([$setup['reservation']->units()->first()->ratePlan->name])
        ->and(collect($document->footer)->pluck('block')->all())->not->toContain('payment_details');

    cleSave($setup);

    expect(array_keys(clRows(clDocument($setup))))->toContain('Total', 'Deposit paid', 'Balance due')
        ->and(collect(clDocument($setup)->footer)->pluck('block')->all())->toContain('payment_details');

    $this->actingAs($setup['user'])->get(clUrl($setup))->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('the Recipient and Cancellation policy switches hide their parts on the letter, and stay offered in the sheet', function () {
    $setup = clSetup();
    clUnit($setup['reservation'], 2);
    RoomRevenuePolicy::factory()->forCode(SystemTransactionCode::CancellationRevenue, PolicyScope::FirstNight)->create(['property_id' => $setup['property']->id, 'text_en' => 'Free until 2 days before.']);

    cleSave($setup, ['show_recipient' => false, 'show_cancellation_policy' => false]);
    $document = clDocument($setup);
    $sheet = app(ConfirmationLetterSheet::class)->for($setup['property']->fresh(), $setup['reservation']->fresh(), Locale::English, true, true);

    expect($document->recipient)->toBe([])
        ->and(collect($document->footer)->pluck('block')->all())->not->toContain('cancellation_policy')
        ->and($sheet->showRecipient)->toBeFalse()
        ->and($sheet->showCancellationPolicy)->toBeFalse()
        ->and($sheet->offersRecipientSwitch)->toBeTrue()
        ->and($sheet->offersCancellationPolicySwitch)->toBeTrue()
        ->and($sheet->recipient)->not->toBe([])
        ->and($sheet->look->fontSize)->toBe($setup['property']->printSetting->font_size)
        ->and($sheet->look->bodyFamily)->toBe($setup['property']->printSetting->font->bodyFamily());

    $setup['property']->confirmationLetterBlocks()->whereIn('block', ['recipient', 'cancellation_policy'])->update(['visible' => false]);
    $sheet = app(ConfirmationLetterSheet::class)->for($setup['property']->fresh(), $setup['reservation']->fresh(), Locale::English, true, true);

    expect($sheet->offersRecipientSwitch)->toBeFalse()
        ->and($sheet->offersCancellationPolicySwitch)->toBeFalse();
});

test('a company booking prints no price even with the Prices switch on', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    $setup['reservation']->forceFill(['company_id' => Company::factory()->for($setup['property'])->create()->id])->save();
    $setup['property']->confirmationLetterBlocks()->update(['visible' => true]);

    cleSave($setup, ['show_prices' => true]);

    expect(array_keys(clRows(clDocument($setup))))->not->toContain('Total', 'Deposit paid', 'Balance due');
});

test('reset drops the edit, so the template prints again, and a second reset is refused', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    clPublish($setup['letter'], "Template for {{guest_name}}.\n\n{{booking_details}}");
    cleSave($setup);
    $url = route('reservations.confirmation-letter.destroy', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, 'locale' => 'en']);

    $this->actingAs($setup['user'])->delete($url)->assertRedirect()->assertInertiaFlash('toast.type', 'success');

    expect(ReservationConfirmationLetter::query()->count())->toBe(0)
        ->and(clDocument($setup)->textBefore)->toContain('Template for Tan Wei Ming.');

    $this->actingAs($setup['user'])->delete($url)->assertInertiaFlash('toast.type', 'error');
});

test('the first edit in a language and a reset are logged, later saves and a refused reset are not', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    $url = route('reservations.confirmation-letter.destroy', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id, 'locale' => 'en']);

    cleSave($setup);
    cleSave($setup, ['body' => 'Second try.']);
    $this->actingAs($setup['user'])->delete($url);
    $this->actingAs($setup['user'])->delete($url);

    $texts = collect(app(ReservationActivityLog::class)->paginate($setup['reservation']->fresh())->items())->pluck('text');

    expect($texts->filter(fn (string $text): bool => str_starts_with($text, 'Confirmation letter'))->values()->all())->toBe([
        'Confirmation letter reset to its template (English)',
        'Confirmation letter edited (English)',
    ]);
});

test('an unknown placeholder or a tick box line is refused without saving', function (string $body) {
    $setup = clSetup();
    clUnit($setup['reservation']);

    cleSave($setup, ['body' => $body])->assertSessionHasErrors('body');

    expect(ReservationConfirmationLetter::query()->count())->toBe(0);
})->with([
    'unknown placeholder' => ['Hello {{room_number}}'],
    'tick box' => ["Hello\n- [ ] I agree"],
    'booking details twice' => ["{{booking_details}}\n{{booking_details}}"],
]);

test('a reservation with no live unit cannot be edited', function () {
    $setup = clSetup();
    clUnit($setup['reservation'])->forceFill(['status' => 'cancelled'])->save();

    cleSave($setup)->assertInertiaFlash('toast.type', 'error');

    expect(ReservationConfirmationLetter::query()->count())->toBe(0);
});

test('save as new letter publishes the edited text in a letter linked to no room type', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    $other = Reservation::factory()->create(['property_id' => $setup['property']->id]);
    clUnit($other);
    cleSave($setup, ['body' => "Island welcome, {{guest_name}}.\n\n{{booking_details}}"]);

    $this->actingAs($setup['user'])->post(cleTemplateUrl($setup), ['locale' => 'en', 'name' => 'Island welcome'])
        ->assertRedirect()->assertInertiaFlash('toast.type', 'success');

    $document = TermsDocument::query()->ofKind(TermsDocumentKind::ConfirmationLetter)->where('name', 'Island welcome')->sole();

    expect($document->is_default)->toBeFalse()
        ->and($document->versions()->forLocale(Locale::English)->orderByDesc('version')->first()->body)->toBe("Island welcome, {{guest_name}}.\n\n{{booking_details}}")
        ->and($setup['property']->roomTypes()->where('letter_document_id', $document->id)->exists())->toBeFalse()
        ->and(ReservationConfirmationLetter::query()->sole()->terms_document_id)->toBe($document->id)
        ->and(clDocument(['property' => $setup['property'], 'reservation' => $other])->textBefore)->not->toContain('Island welcome');
});

test('save as new letter needs an edit, a free name and settings.manage', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);

    $this->actingAs($setup['user'])->post(cleTemplateUrl($setup), ['locale' => 'en', 'name' => 'Island welcome'])
        ->assertInertiaFlash('toast.type', 'error');

    cleSave($setup);

    $this->actingAs($setup['user'])->post(cleTemplateUrl($setup), ['locale' => 'en', 'name' => $setup['letter']->name])
        ->assertSessionHasErrors('name');

    $clerk = User::factory()->for($setup['property'])->withPermissions(['reservations.view', 'reservations.manage'])->create();

    $this->actingAs($clerk)->post(cleTemplateUrl($setup), ['locale' => 'en', 'name' => 'Island welcome'])->assertForbidden();

    expect(TermsDocument::query()->ofKind(TermsDocumentKind::ConfirmationLetter)->count())->toBe(1);
});

test('the edit routes need reservations.manage and refuse another property\'s reservation', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    $viewer = User::factory()->for($setup['property'])->withPermissions(['reservations.view'])->create();
    $stranger = User::factory()->withRole(DefaultRoleEnum::Owner)->create();
    $other = Reservation::factory()->create(['property_id' => $stranger->property_id]);
    $otherUrl = route('reservations.confirmation-letter.update', ['property' => $setup['property']->code, 'reservation' => $other->id]);

    $this->actingAs($viewer)->put(route('reservations.confirmation-letter.update', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]), ['locale' => 'en', 'body' => 'x', 'show_recipient' => true, 'show_prices' => true, 'show_cancellation_policy' => true, 'show_payment_details' => true])->assertForbidden();
    $this->actingAs($setup['user'])->put($otherUrl, ['locale' => 'en', 'body' => 'x', 'show_recipient' => true, 'show_prices' => true, 'show_cancellation_policy' => true, 'show_payment_details' => true])->assertNotFound();
    $this->actingAs($setup['user'])->delete($otherUrl.'?locale=en')->assertNotFound();

    expect(ReservationConfirmationLetter::query()->count())->toBe(0);
});

test('the reservation page sends the sheet data only when asked, in the asked language', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    cleSave($setup, ['locale' => 'ms', 'body' => "Salam {{guest_name}}.\n\n{{booking_details}}", 'show_payment_details' => false]);
    $url = route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $this->actingAs($setup['user'])->get($url)->assertInertia(fn ($page) => $page->missing('confirmationLetter'));

    $sheet = $this->actingAs($setup['user'])
        ->get($url.'?letter_locale=ms', ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'reservations/show', 'X-Inertia-Partial-Data' => 'confirmationLetter', 'X-Inertia-Version' => Inertia::getVersion()])
        ->assertOk()
        ->json('props.confirmationLetter');

    expect($sheet['locale'])->toBe('ms')
        ->and($sheet['body'])->toBe("Salam {{guest_name}}.\n\n{{booking_details}}")
        ->and($sheet['placeholderValues']['guest_name'])->toBe('Tan Wei Ming')
        ->and($sheet['edited'])->toBeTrue()
        ->and($sheet['sourceName'])->toBe($setup['letter']->name)
        ->and($sheet['showPaymentDetails'])->toBeFalse()
        ->and($sheet['canEdit'])->toBeTrue()
        ->and($sheet['canSaveAsTemplate'])->toBeTrue()
        ->and($sheet['bookingHeading'])->toBe(__('Your booking', [], 'ms'))
        ->and(collect($sheet['bookingRows'])->pluck('block')->all())->toContain('stay_dates', 'total_price')
        ->and(collect($sheet['locales'])->pluck('value')->all())->toBe(['ms', 'en']);
});

test('the sheet is read-only for a user without reservations.manage', function () {
    $setup = clSetup();
    clUnit($setup['reservation']);
    $viewer = User::factory()->for($setup['property'])->withPermissions(['reservations.view', 'settings.manage'])->create();

    $url = route('reservations.show', ['property' => $setup['property']->code, 'reservation' => $setup['reservation']->id]);

    $this->actingAs($viewer)->get($url)->assertOk();

    $sheet = $this->actingAs($viewer)
        ->get(
            $url,
            ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'reservations/show', 'X-Inertia-Partial-Data' => 'confirmationLetter', 'X-Inertia-Version' => Inertia::getVersion()],
        )
        ->assertOk()
        ->json('props.confirmationLetter');

    expect($sheet['canEdit'])->toBeFalse()
        ->and($sheet['canSaveAsTemplate'])->toBeFalse()
        ->and($sheet['bookingRows'])->not->toBeEmpty();
});

test('the sheet look has the logo only while Show logo is on, and the Settings look never has it', function () {
    Storage::fake('local');
    $setup = clSetup();
    $setup['property']->addMedia(UploadedFile::fake()->image('logo.png'))->toMediaCollection(Property::LOGO);
    $setup['property']->printSetting->update(['show_logo' => true]);
    $property = $setup['property']->fresh();

    expect(PrintLookData::forProperty($property, withLogo: true)->logoUrl)->toStartWith(route('property.logo', $property->code, absolute: false))
        ->and(PrintLookData::forProperty($property)->logoUrl)->toBeNull();

    $this->actingAs($setup['user'])->get(PrintLookData::forProperty($property, withLogo: true)->logoUrl)->assertOk();

    $property->printSetting->update(['show_logo' => false]);

    expect(PrintLookData::forProperty($property->fresh(), withLogo: true)->logoUrl)->toBeNull();
});
