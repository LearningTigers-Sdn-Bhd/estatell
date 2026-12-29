<?php

use App\Actions\Property\ChangeDocumentPrefix;
use App\Enums\DocumentType;
use App\Models\Property;
use App\Models\PropertyDocumentPrefixHistory;
use App\Models\User;
use App\Services\NightAudit\NextDocumentNumber;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

function documentPrefixRoute(Property $property): string
{
    return route('admin.properties.document-prefix.update', $property->code);
}

beforeEach(function () {
    $this->property = Property::factory()->create(['name' => 'Grand River Hotel']);
    $this->admin = User::factory()->admin()->withTwoFactor()->create();
});

test('an admin changes the prefix of a live property and it is logged', function () {
    $this->actingAs($this->admin)
        ->put(documentPrefixRoute($this->property), ['document_prefix' => ' gr '])
        ->assertRedirect(route('admin.properties.show', $this->property->code))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Document prefix set to GR.']);

    expect($this->property->refresh()->document_prefix)->toBe('GR')
        ->and($this->property->documentPrefixHistories()->orderBy('id')->pluck('prefix')->all())->toBe(['GRH', 'GR']);

    $activity = Activity::query()->sole();

    expect($activity->event)->toBe('property.document-prefix-changed')
        ->and($activity->causer->is($this->admin))->toBeTrue()
        ->and($activity->subject->is($this->property))->toBeTrue()
        ->and($activity->properties->all())->toBe(['from' => 'GRH', 'to' => 'GR']);
});

test('the next document uses the new prefix and the running number continues', function () {
    $first = app(NextDocumentNumber::class)($this->property, DocumentType::Invoice);

    app(ChangeDocumentPrefix::class)($this->admin, $this->property, 'GR');
    $second = app(NextDocumentNumber::class)($this->property->refresh(), DocumentType::Invoice);

    expect($first->reference)->toBe('GRH-26700001')
        ->and($second->reference)->toBe('GR-26700002');
});

test('a prefix is refused when it is malformed or taken', function (string $prefix, string $message) {
    $other = Property::factory()->create(['name' => 'Pulau Inn']);
    PropertyDocumentPrefixHistory::factory()->create(['property_id' => $other->id, 'prefix' => 'OLD']);
    DB::table('property_code_counters')->insertOrIgnore(['prefix' => 'QZ', 'last_number' => 1101]);

    $this->actingAs($this->admin)
        ->put(documentPrefixRoute($this->property), ['document_prefix' => $prefix])
        ->assertSessionHasErrors(['document_prefix' => $message]);

    expect($this->property->refresh()->document_prefix)->toBe('GRH')
        ->and(Activity::query()->count())->toBe(0);
})->with([
    'empty' => ['', 'Enter a prefix.'],
    'one letter' => ['G', 'Use 2 to 6 letters or numbers.'],
    'seven letters' => ['GRANDRI', 'Use 2 to 6 letters or numbers.'],
    'a dash' => ['GR-H', 'Use 2 to 6 letters or numbers.'],
    'the direct property code prefix' => ['ES', 'ES is reserved for property codes.'],
    'a partner property code prefix' => ['QZ', 'This prefix is already taken.'],
    'held by another property' => ['PUI', 'This prefix is already taken.'],
    'once held by another property' => ['OLD', 'This prefix is already taken.'],
]);

test('the action refuses a prefix another property took after validation', function () {
    Property::factory()->create(['name' => 'Pulau Inn']);

    expect(app(ChangeDocumentPrefix::class)($this->admin, $this->property, 'PUI'))->toBeFalse()
        ->and($this->property->refresh()->document_prefix)->toBe('GRH')
        ->and(Activity::query()->count())->toBe(0);
});

test('a property can take its own old prefix again', function () {
    $this->actingAs($this->admin)->put(documentPrefixRoute($this->property), ['document_prefix' => 'GR']);
    $this->put(documentPrefixRoute($this->property), ['document_prefix' => 'GRH'])->assertSessionHasNoErrors();

    expect($this->property->refresh()->document_prefix)->toBe('GRH')
        ->and($this->property->documentPrefixHistories()->count())->toBe(2);
});

test('saving the current prefix changes and logs nothing', function () {
    $this->actingAs($this->admin)
        ->put(documentPrefixRoute($this->property), ['document_prefix' => 'GRH'])
        ->assertSessionHasNoErrors();

    expect($this->property->documentPrefixHistories()->count())->toBe(1)
        ->and(Activity::query()->count())->toBe(0);
});

test('only admins can change the prefix', function () {
    $partnerUser = User::factory()->partner()->create();
    $this->property->forceFill(['partner_id' => $partnerUser->partner_id])->save();
    $staff = User::factory()->for($this->property)->create();

    $this->actingAs($partnerUser)->put(documentPrefixRoute($this->property), ['document_prefix' => 'GR'])->assertNotFound();
    $this->actingAs($staff)->put(documentPrefixRoute($this->property), ['document_prefix' => 'GR'])->assertNotFound();

    expect($this->property->refresh()->document_prefix)->toBe('GRH');
});

test('two-factor is required to change the prefix', function () {
    config(['estatell.support_require_two_factor' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->put(documentPrefixRoute($this->property), ['document_prefix' => 'GR'])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    expect($this->property->refresh()->document_prefix)->toBe('GRH');
});

test('the property page shows the prefix', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.properties.show', $this->property->code))
        ->assertInertia(fn (Assert $page) => $page->where('property.documentPrefix', 'GRH'));
});
