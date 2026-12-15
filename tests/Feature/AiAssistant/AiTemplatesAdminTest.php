<?php

use App\Enums\AiRuleBlockKind;
use App\Enums\AiTemplateStatus;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

function theDefaultAiTemplateForAdmin(): AiTemplate
{
    return AiTemplate::query()->where('key', AiTemplate::DEFAULT_KEY)->sole();
}

test('admins see the templates with Default first, its version and the properties on it', function () {
    $default = theDefaultAiTemplateForAdmin();
    $defaultLive = $default->liveVersion()->sole();
    AiRuleVersion::factory()->forProperty(basedOn: $defaultLive)->published()->create();
    AiRuleVersion::factory()->forProperty(basedOn: $defaultLive)->published()->create();
    AiTemplate::factory()->draft()->create(['name' => 'Resort']);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ai-templates/index')
            ->has('templates', 2)
            ->where('templates.0.key', 'default')
            ->where('templates.0.liveNumber', $defaultLive->number)
            ->where('templates.0.propertiesCount', 2)
            ->where('templates.0.transitions', [['value' => 'draft', 'label' => 'Back to draft']])
            ->where('templates.0.deleteBlockedReason', 'Default cannot be deleted. New properties start on it.')
            ->where('templates.1.name', 'Resort')
            ->where('templates.1.liveNumber', null)
            ->where('templates.1.transitions', [])
            ->where('templates.1.deleteBlockedReason', null)
            ->where('copyOptions', [['value' => (string) $default->id, 'label' => $default->name]]));
});

test('property staff cannot open or change the AI templates', function () {
    $owner = User::factory()->owner()->create();
    $template = AiTemplate::factory()->draft()->create();

    $this->actingAs($owner)->get(route('admin.ai-templates.index'))->assertNotFound();
    $this->actingAs($owner)->delete(route('admin.ai-templates.destroy', $template))->assertNotFound();

    expect($template->fresh())->not->toBeNull();
});

test('writes need two factor', function () {
    config(['estatell.support_require_two_factor' => true]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('admin.ai-templates.store'), ['name' => 'Resort', 'copy_from_id' => theDefaultAiTemplateForAdmin()->id])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Two-factor required for this action.']);

    expect(AiTemplate::query()->count())->toBe(1);
});

test('adding a template copies the live rules of the source into a draft, locked rules included', function () {
    $source = AiTemplate::factory()->create(['name' => 'Source']);
    $live = AiRuleVersion::factory()->forTemplate($source)->published()->create();
    $locked = addAlwaysAiRule($live, 'Never promise a refund.', 1, locked: true);
    $editable = AiRule::factory()->for($live, 'version')->forQuestion('asks about weddings')->create(['position' => 2]);
    $if = startAiRuleAt(addAiRuleBlock($editable, AiRuleBlockKind::If, 'the date is within 30 days'));
    addAiRuleArrow($if, addAiRuleBlock($editable, AiRuleBlockKind::Step, 'hand over'), 'yes');
    $sourceDraft = AiRuleVersion::factory()->forTemplate($source)->draft()->create();
    addAlwaysAiRule($sourceDraft, 'Not published yet.', 1);

    $this->actingAs($admin = User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.store'), ['name' => 'Resort', 'copy_from_id' => $source->id])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Resort added as a draft.']);

    $template = AiTemplate::query()->where('name', 'Resort')->sole();
    $version = $template->versions()->with('rules.blocks', 'rules.connections')->sole();

    expect($template->key)->toBe('resort')
        ->and($template->status)->toBe(AiTemplateStatus::Draft)
        ->and($version->number)->toBeNull()
        ->and($version->rules->pluck('key')->all())->toBe([$locked->key, $editable->key])
        ->and($version->rules->pluck('is_locked')->all())->toBe([true, false])
        ->and($version->rules[1]->question)->toBe('asks about weddings')
        ->and($version->rules[1]->blocks->pluck('wording')->all())->toBe(['the date is within 30 days', 'hand over'])
        ->and($version->rules[1]->connections->pluck('exit')->all())->toBe(['start', 'yes'])
        ->and($version->rules[1]->connections->first()->to_block_id)->toBe($version->rules[1]->blocks->first()->id)
        ->and($version->rules->flatMap->blocks->pluck('wording'))->not->toContain('Not published yet.')
        ->and(Activity::query()->where('event', 'ai-template.created')->sole()->causer_id)->toBe($admin->id);
});

test('a taken key gets a number', function () {
    AiTemplate::factory()->create(['key' => 'resort']);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.store'), ['name' => 'Resort', 'copy_from_id' => theDefaultAiTemplateForAdmin()->id]);

    expect(AiTemplate::query()->where('key', 'resort-2')->exists())->toBeTrue();
});

test('a template with no live version cannot be copied', function () {
    $source = AiTemplate::factory()->draft()->create();
    AiRuleVersion::factory()->forTemplate($source)->draft()->create();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.store'), ['name' => 'Resort', 'copy_from_id' => $source->id])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'That template has no published rules to copy. Pick another one.']);

    expect(AiTemplate::query()->where('name', 'Resort')->exists())->toBeFalse();
});

test('a template becomes available only after its first publish', function () {
    $template = AiTemplate::factory()->draft()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)
        ->put(route('admin.ai-templates.status.update', $template), ['status' => 'available'])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'That change did not apply. Reload the page and try again.']);

    expect($template->refresh()->status)->toBe(AiTemplateStatus::Draft);

    AiRuleVersion::factory()->forTemplate($template)->published()->create();

    $this->actingAs($admin)
        ->put(route('admin.ai-templates.status.update', $template), ['status' => 'available'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Template saved.']);

    expect($template->refresh()->status)->toBe(AiTemplateStatus::Available)
        ->and(Activity::query()->where('event', 'ai-template.status-changed')->count())->toBe(1);
});

test('Default cannot be retired', function () {
    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->put(route('admin.ai-templates.status.update', theDefaultAiTemplateForAdmin()), ['status' => 'retired']);

    expect(theDefaultAiTemplateForAdmin()->status)->toBe(AiTemplateStatus::Available)
        ->and(Activity::query()->where('event', 'ai-template.status-changed')->exists())->toBeFalse();
});

test('deleting a template removes it with every version', function () {
    $template = AiTemplate::factory()->create();
    addAlwaysAiRule(AiRuleVersion::factory()->forTemplate($template)->published()->create(), 'Be kind.', 1);
    AiRuleVersion::factory()->forTemplate($template)->draft()->create();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->delete(route('admin.ai-templates.destroy', $template))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => $template->name.' deleted.']);

    expect($template->fresh())->toBeNull()
        ->and(AiRuleVersion::query()->where('ai_template_id', $template->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'ai-template.deleted')->exists())->toBeTrue();
});

test('Default and a template a property is based on cannot be deleted', function () {
    $template = AiTemplate::factory()->create();
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    AiRuleVersion::factory()->forProperty(Property::factory()->create(), $live)->draft()->create();
    $admin = User::factory()->admin()->withTwoFactor()->create();

    foreach ([theDefaultAiTemplateForAdmin(), $template] as $refused) {
        $this->actingAs($admin)
            ->delete(route('admin.ai-templates.destroy', $refused))
            ->assertInertiaFlash('toast', ['type' => 'error', 'message' => $refused->name.' was not deleted. It is Default or properties use it.']);

        expect($refused->fresh())->not->toBeNull();
    }

    expect(Activity::query()->where('event', 'ai-template.deleted')->exists())->toBeFalse();
});
