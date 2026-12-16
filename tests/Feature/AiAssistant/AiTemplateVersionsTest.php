<?php

use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/AiRuleSetup.php';

test('the Versions tab lists each published version newest first, with who published it', function () {
    $template = AiTemplate::factory()->create();
    $aina = User::factory()->admin()->create(['name' => 'Aina']);
    AiRuleVersion::factory()->forTemplate($template)->published()->create(['published_by_user_id' => $aina->id]);
    AiRuleVersion::factory()->forTemplate($template)->published()->create();
    AiRuleVersion::factory()->forTemplate($template)->draft()->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.ai-templates.versions', $template))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/ai-templates/versions')
            ->where('template.liveNumber', 2)
            ->where('template.hasDraft', true)
            ->has('template.versions', 2)
            ->where('template.versions.0.number', 2)
            ->where('template.versions.0.isLive', true)
            ->where('template.versions.1.number', 1)
            ->where('template.versions.1.isLive', false)
            ->where('template.versions.1.publishedBy', 'Aina'));
});

test('restore copies an old version into the draft and leaves the live version alone', function () {
    $template = AiTemplate::factory()->create();
    $old = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $oldRule = addAlwaysAiRule($old, 'Old wording.', 1, locked: true);
    $live = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($live, 'Live wording.', 1);
    $draft = AiRuleVersion::factory()->forTemplate($template)->draft()->create();
    addAlwaysAiRule($draft, 'Draft wording.', 1);

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.versions.restore', [$template, $old]))
        ->assertRedirect(route('admin.ai-templates.show', $template))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'v1 copied into the draft. Guests keep the live rules until you publish.']);

    $restored = $template->versions()->draft()->with('rules.blocks')->sole();
    expect($restored->id)->toBe($draft->id)
        ->and($restored->rules)->toHaveCount(1)
        ->and($restored->rules[0]->key)->toBe($oldRule->key)
        ->and($restored->rules[0]->is_locked)->toBeTrue()
        ->and($restored->rules[0]->blocks[0]->wording)->toBe('Old wording.')
        ->and($live->rules()->first()->blocks()->first()->wording)->toBe('Live wording.')
        ->and(Activity::query()->where('event', 'ai-template.restored')->exists())->toBeTrue();
});

test('a version of another template cannot be restored', function () {
    $template = AiTemplate::factory()->create();
    $other = AiRuleVersion::factory()->forTemplate()->published()->create();

    $this->actingAs(User::factory()->admin()->withTwoFactor()->create())
        ->post(route('admin.ai-templates.versions.restore', [$template, $other]))
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'That version cannot be restored. Reload the page and try again.']);

    expect($template->versions()->draft()->exists())->toBeFalse();
});

test('property staff cannot open the versions or restore one', function () {
    $template = AiTemplate::factory()->create();
    $version = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)->get(route('admin.ai-templates.versions', $template))->assertNotFound();
    $this->actingAs($owner)->post(route('admin.ai-templates.versions.restore', [$template, $version]))->assertNotFound();
});
