<?php

use App\Enums\AiRuleBlockKind;
use App\Enums\AiRuleUpdateKind;
use App\Enums\AiTool;
use App\Models\AiRule;
use App\Models\AiRuleVersion;
use App\Models\AiTemplate;
use App\Models\Property;
use App\Services\AiAssistant\AiRuleLineBuilder;
use App\Services\AiAssistant\AiTemplateUpdateComparison;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Str;

require_once __DIR__.'/../Support/AiRuleSetup.php';

/**
 * The line the builder makes for one rule.
 */
function builtAiRuleLine(AiRule $rule): string
{
    return app(AiRuleLineBuilder::class)->line($rule->load(['blocks.needs', 'connections']));
}

test('an always rule keeps its wording word for word', function () {
    $rule = AiRule::factory()->create();
    startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'Keep replies short and friendly. Use plain text with short lists when they help.'));

    expect(builtAiRuleLine($rule))->toBe('Keep replies short and friendly. Use plain text with short lists when they help.');
});

test('a line gets a capital letter and a full stop unless it already ends a sentence', function () {
    $plain = AiRule::factory()->create();
    startAiRuleAt(addAiRuleBlock($plain, AiRuleBlockKind::Step, 'keep replies short'));
    $question = AiRule::factory()->create();
    startAiRuleAt(addAiRuleBlock($question, AiRuleBlockKind::Step, 'ask: is this your first stay?'));

    expect(builtAiRuleLine($plain))->toBe('Keep replies short.')
        ->and(builtAiRuleLine($question))->toBe('Ask: is this your first stay?');
});

test('a when rule joins its steps with then', function () {
    $rule = AiRule::factory()->forQuestion('asks about parking')->create();
    $say = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say parking is free'));
    $map = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'share the map');
    addAiRuleArrow($say, $map);

    expect(builtAiRuleLine($rule))->toBe('When the guest asks about parking: say parking is free, then share the map.');
});

test('the steps after a merge both branches reach come after the whole choice', function () {
    $rule = AiRule::factory()->forQuestion('asks about a wedding')->create();
    $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the date is within 30 days'));
    $handOver = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over');
    $share = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'share the events page');
    $merge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $thank = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'thank them');
    addAiRuleArrow($if, $handOver, 'yes');
    addAiRuleArrow($if, $share, 'else');
    addAiRuleArrow($handOver, $merge);
    addAiRuleArrow($share, $merge);
    addAiRuleArrow($merge, $thank);

    expect(builtAiRuleLine($rule))->toBe('When the guest asks about a wedding: if the date is within 30 days, hand over; otherwise, share the events page; then thank them.');
});

test('steps after a second merge stay in the line', function () {
    $rule = AiRule::factory()->create();
    $one = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'one'));
    $firstMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $two = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'two');
    $secondMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    addAiRuleArrow($one, $firstMerge);
    addAiRuleArrow($firstMerge, $two);
    addAiRuleArrow($two, $secondMerge);
    addAiRuleArrow($secondMerge, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'three'));

    expect(builtAiRuleLine($rule))->toBe('One, then two, then three.');
});

test('steps after a second merge inside one branch stay in that branch', function () {
    $rule = AiRule::factory()->forQuestion('asks for a room')->create();
    $call = startAiRuleAt(addAiToolBlock($rule, AiTool::CheckRoomsAndPrices));
    $firstMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $list = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms');
    $secondMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    addAiRuleArrow($call, $firstMerge, 'found');
    addAiRuleArrow($firstMerge, $list);
    addAiRuleArrow($list, $secondMerge);
    addAiRuleArrow($secondMerge, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'share the map'));
    addAiRuleArrow($call, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over'), 'none');

    expect(builtAiRuleLine($rule))->toBe('When the guest asks for a room: call CheckRoomsAndPrices; when it finds something, list the rooms, then share the map; when it finds nothing, hand over.');
});

test('merges that follow each other directly count as one', function () {
    $rule = AiRule::factory()->forQuestion('asks about a wedding')->create();
    $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the date is soon'));
    $handOver = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over');
    $share = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'share the events page');
    $firstMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $secondMerge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    addAiRuleArrow($if, $handOver, 'yes');
    addAiRuleArrow($if, $share, 'else');
    addAiRuleArrow($handOver, $firstMerge);
    addAiRuleArrow($share, $secondMerge);
    addAiRuleArrow($firstMerge, $secondMerge);
    addAiRuleArrow($secondMerge, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'thank them'));

    expect(builtAiRuleLine($rule))->toBe('When the guest asks about a wedding: if the date is soon, hand over; otherwise, share the events page; then thank them.');
});

test('a choice with an empty else leaves out otherwise', function () {
    $rule = AiRule::factory()->forQuestion('asks for a late check-out')->create();
    $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'it is a weekend'));
    $handOver = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'hand over');
    addAiRuleArrow($if, $handOver, 'yes');

    expect(builtAiRuleLine($rule))->toBe('When the guest asks for a late check-out: if it is a weekend, hand over.');
});

test('a merge only one branch reaches stays in that branch', function () {
    $rule = AiRule::factory()->forQuestion('asks about breakfast')->create();
    $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay has breakfast'));
    $times = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'give the times');
    $merge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $menu = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'share the menu');
    $plan = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'suggest the breakfast plan once');
    addAiRuleArrow($if, $times, 'yes');
    addAiRuleArrow($if, $plan, 'else');
    addAiRuleArrow($times, $merge);
    addAiRuleArrow($merge, $menu);

    expect(builtAiRuleLine($rule))->toBe('When the guest asks about breakfast: if the stay has breakfast, give the times, then share the menu; otherwise, suggest the breakfast plan once.');
});

test('a tool block calls the tool by its code name, with only the exits that are filled', function (AiTool $tool, array $exits, string $line) {
    $rule = AiRule::factory()->forQuestion('asks for a room')->create();
    $call = startAiRuleAt(addAiToolBlock($rule, $tool));

    foreach ($exits as $exit => $wording) {
        addAiRuleArrow($call, addAiRuleBlock($rule, AiRuleBlockKind::Step, $wording), $exit);
    }

    expect(builtAiRuleLine($rule))->toBe($line);
})->with([
    'found and none' => [AiTool::CheckRoomsAndPrices, ['found' => 'list the rooms', 'none' => 'hand over'], 'When the guest asks for a room: call CheckRoomsAndPrices; when it finds something, list the rooms; when it finds nothing, hand over.'],
    'found only' => [AiTool::CheckRoomsAndPrices, ['found' => 'list the rooms'], 'When the guest asks for a room: call CheckRoomsAndPrices; when it finds something, list the rooms.'],
    'none only' => [AiTool::CheckRoomsAndPrices, ['none' => 'hand over'], 'When the guest asks for a room: call CheckRoomsAndPrices; when it finds nothing, hand over.'],
    'one exit' => [AiTool::HandOver, ['next' => 'say the team will reply soon'], 'When the guest asks for a room: call HandOver, then say the team will reply soon.'],
    'no exit filled' => [AiTool::HandOver, [], 'When the guest asks for a room: call HandOver.'],
]);

test('the steps after a merge both tool exits reach come after the whole tool block', function () {
    $rule = AiRule::factory()->forQuestion('asks for a room')->create();
    $call = startAiRuleAt(addAiToolBlock($rule, AiTool::CheckRoomsAndPrices));
    $list = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms');
    $sorry = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say sorry');
    $merge = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
    $thank = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'thank them');
    addAiRuleArrow($call, $list, 'found');
    addAiRuleArrow($call, $sorry, 'none');
    addAiRuleArrow($list, $merge);
    addAiRuleArrow($sorry, $merge);
    addAiRuleArrow($merge, $thank);

    expect(builtAiRuleLine($rule))->toBe('When the guest asks for a room: call CheckRoomsAndPrices; when it finds something, list the rooms; when it finds nothing, say sorry; then thank them.');
});

test('a need block before a tool asks for the tool\'s details, then the admin\'s own', function () {
    $rule = AiRule::factory()->forQuestion('asks about a room for a family')->create();
    $need = startAiRuleAt(addAiNeedBlock($rule, ['whether they bring a pet']));
    $call = addAiToolBlock($rule, AiTool::CheckRoomsAndPrices);
    addAiRuleArrow($need, $call);
    addAiRuleArrow($call, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms'), 'found');

    expect(builtAiRuleLine($rule))->toBe('When the guest asks about a room for a family: first make sure you know the arrival date, the departure date, the number of adults and whether they bring a pet, and ask for the missing ones; then call CheckRoomsAndPrices; when it finds something, list the rooms.');
});

test('a need block words one detail, two details and no next step', function (array $details, bool $withNext, string $line) {
    $rule = AiRule::factory()->forQuestion('asks to be called back')->create();
    $need = startAiRuleAt(addAiNeedBlock($rule, $details));

    if ($withNext) {
        addAiRuleArrow($need, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say the team will call'));
    }

    expect(builtAiRuleLine($rule))->toBe($line);
})->with([
    'one detail' => [['the guest\'s phone number'], true, 'When the guest asks to be called back: first make sure you know the guest\'s phone number, and ask for it if it is missing; then say the team will call.'],
    'two details' => [['the guest\'s name', 'the guest\'s phone number'], true, 'When the guest asks to be called back: first make sure you know the guest\'s name and the guest\'s phone number, and ask for the missing ones; then say the team will call.'],
    'no next step' => [['the guest\'s phone number'], false, 'When the guest asks to be called back: first make sure you know the guest\'s phone number, and ask for it if it is missing.'],
]);

test('a need block takes tool details only from the block right after it', function () {
    $rule = AiRule::factory()->forQuestion('asks for a room')->create();
    $need = startAiRuleAt(addAiNeedBlock($rule, ['the guest\'s name']));
    $greet = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'greet them');
    addAiRuleArrow($need, $greet);
    addAiRuleArrow($greet, addAiToolBlock($rule, AiTool::CheckRoomsAndPrices));

    expect(builtAiRuleLine($rule))->toBe('When the guest asks for a room: first make sure you know the guest\'s name, and ask for it if it is missing; then greet them, then call CheckRoomsAndPrices.');
});

test('each tool\'s guest details are required fields of its schema', function (AiTool $tool) {
    $class = new ReflectionClass('App\\Ai\\Tools\\'.$tool->value);
    $schema = $class->newInstanceWithoutConstructor()->schema(new JsonSchemaTypeFactory);
    $required = (new JsonSchemaTypeFactory)->object($schema)->toArray()['required'] ?? [];

    expect(array_diff(array_keys($tool->guestNeeds()), $required))->toBe([]);
})->with(AiTool::forTemplates());

test('a line lists the tools its rule calls, once each', function () {
    $version = AiRuleVersion::factory()->forTemplate(AiTemplate::factory()->create())->published()->create();
    addAlwaysAiRule($version, 'Keep replies short.', 1);
    $rule = AiRule::factory()->for($version, 'version')->forQuestion('asks for a room')->create(['position' => 2]);
    $check = startAiRuleAt(addAiToolBlock($rule, AiTool::CheckRoomsAndPrices));
    $handOver = addAiToolBlock($rule, AiTool::HandOver);
    $again = addAiToolBlock($rule, AiTool::CheckRoomsAndPrices);
    addAiRuleArrow($check, $handOver, 'none');
    addAiRuleArrow($check, $again, 'found');

    expect(array_column(app(AiRuleLineBuilder::class)->forVersion($version), 'tools'))
        ->toBe([[], [AiTool::CheckRoomsAndPrices, AiTool::HandOver]]);
});

test('a flow that cannot be built throws and names the block or rule', function (Closure $build, string $message) {
    $rule = AiRule::factory()->forQuestion('asks about rooms')->create(['key' => '00000000-0000-0000-0000-000000000001']);
    $build($rule);

    expect(fn () => builtAiRuleLine($rule))->toThrow(LogicException::class, $message);
})->with([
    'a loop' => [function (AiRule $rule): void {
        $first = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'check rooms', 'Check rooms'));
        $second = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list them');
        addAiRuleArrow($first, $second);
        addAiRuleArrow($second, $first);
    }, 'Block [Check rooms] leads back to itself.'],
    'a loop through two merges' => [function (AiRule $rule): void {
        $first = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Merge, null, 'Start again'));
        $step = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'ask for the dates');
        $second = addAiRuleBlock($rule, AiRuleBlockKind::Merge);
        $other = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'check them');
        addAiRuleArrow($first, $step);
        addAiRuleArrow($step, $second);
        addAiRuleArrow($second, $other);
        addAiRuleArrow($other, $first);
    }, 'Block [Start again] leads back to itself.'],
    'a rule with nothing after its trigger' => [function (AiRule $rule): void {
        addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms');
    }, 'Rule [00000000-0000-0000-0000-000000000001] has no first block.'],
    'a when rule with no question' => [function (AiRule $rule): void {
        $rule->update(['question' => '  ']);
        startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms'));
    }, 'Rule [00000000-0000-0000-0000-000000000001] has no question.'],
    'an if with nothing on yes' => [function (AiRule $rule): void {
        $if = startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::If, 'the stay is 3 nights or more', '3 nights or more'));
        $else = addAiRuleBlock($rule, AiRuleBlockKind::Step, 'say the usual price');
        addAiRuleArrow($if, $else, 'else');
    }, 'Block [3 nights or more] has no Yes step.'],
    'a tool block with no tool' => [function (AiRule $rule): void {
        startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Tool, null, 'New tool'));
    }, 'Block [New tool] has no tool.'],
    'a need block with nothing to ask' => [function (AiRule $rule): void {
        $need = startAiRuleAt(addAiNeedBlock($rule, ['  '], 'Ask first'));
        addAiRuleArrow($need, addAiRuleBlock($rule, AiRuleBlockKind::Step, 'list the rooms'));
    }, 'Block [Ask first] has nothing to ask.'],
    'empty wording' => [function (AiRule $rule): void {
        startAiRuleAt(addAiRuleBlock($rule, AiRuleBlockKind::Step, '  ', 'Be kind'));
    }, 'Block [Be kind] has no text.'],
]);

test('a version lists its always rules before its when rules', function () {
    $version = AiRuleVersion::factory()->forTemplate(AiTemplate::factory()->create())->published()->create();
    $parking = AiRule::factory()->for($version, 'version')->forQuestion('asks about parking')->create(['position' => 1]);
    startAiRuleAt(addAiRuleBlock($parking, AiRuleBlockKind::Step, 'say parking is free'));
    addAlwaysAiRule($version, 'Keep replies short.', 2);

    expect(array_column(app(AiRuleLineBuilder::class)->forVersion($version), 'text'))
        ->toBe(['Keep replies short.', 'When the guest asks about parking: say parking is free.']);
});

test('a property gets its live rules and its template\'s locked rules in order, template first on a tie', function () {
    $property = Property::factory()->create();
    $template = AiTemplate::factory()->create();
    $oldTemplateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($oldTemplateVersion, 'Old locked rule.', 1, locked: true);
    $liveTemplateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($liveTemplateVersion, 'Never promise a refund.', 1, locked: true);
    addAlwaysAiRule($liveTemplateVersion, 'Template copy of an editable rule.', 2);
    addAlwaysAiRule($liveTemplateVersion, 'Never share the Wi-Fi password.', 3, locked: true);

    $oldPropertyVersion = AiRuleVersion::factory()->forProperty($property, $oldTemplateVersion)->published()->create();
    addAlwaysAiRule($oldPropertyVersion, 'Old property rule.', 1);
    $livePropertyVersion = AiRuleVersion::factory()->forProperty($property, $oldTemplateVersion)->published()->create();
    addAlwaysAiRule($livePropertyVersion, 'Keep replies short.', 2);
    addAlwaysAiRule($livePropertyVersion, 'Mention the sunset deck.', 3);
    $draft = AiRuleVersion::factory()->forProperty($property)->draft()->create();
    addAlwaysAiRule($draft, 'Draft rule.', 1);

    expect(app(AiRuleLineBuilder::class)->forProperty($property))->toBe([
        ['position' => 1, 'text' => 'Never promise a refund.', 'tools' => []],
        ['position' => 2, 'text' => 'Keep replies short.', 'tools' => []],
        ['position' => 3, 'text' => 'Never share the Wi-Fi password.', 'tools' => []],
        ['position' => 4, 'text' => 'Mention the sunset deck.', 'tools' => []],
    ]);
});

test('a property with no published rules gets no lines', function () {
    $property = Property::factory()->create();
    AiRuleVersion::factory()->forProperty($property)->draft()->create();

    expect(app(AiRuleLineBuilder::class)->forProperty($property))->toBeNull();
});

test('a rule that becomes locked replaces the property\'s copy of it', function () {
    $key = (string) Str::uuid();
    $property = Property::factory()->create();
    $template = AiTemplate::factory()->create();
    $takenVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($takenVersion, 'Old wording.', 1)->update(['key' => $key]);
    $liveTemplateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($liveTemplateVersion, 'Template wording.', 1, locked: true)->update(['key' => $key]);

    $propertyVersion = AiRuleVersion::factory()->forProperty($property, $takenVersion)->published()->create();
    addAlwaysAiRule($propertyVersion, 'Property wording.', 1)->update(['key' => $key]);

    expect(array_column(app(AiRuleLineBuilder::class)->forProperty($property), 'text'))->toBe(['Template wording.']);
});

test('a rule that becomes unlocked stays From template until the property takes its own copy', function () {
    $key = (string) Str::uuid();
    $property = Property::factory()->create();
    $template = AiTemplate::factory()->create();
    $takenVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($takenVersion, 'Never promise a refund.', 1, locked: true)->update(['key' => $key]);
    $liveTemplateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($liveTemplateVersion, 'Hand over refund questions.', 1)->update(['key' => $key]);

    $propertyVersion = AiRuleVersion::factory()->forProperty($property, $takenVersion)->published()->create();
    addAlwaysAiRule($propertyVersion, 'Keep replies short.', 2);

    expect(array_column(app(AiRuleLineBuilder::class)->forProperty($property), 'text'))
        ->toBe(['Hand over refund questions.', 'Keep replies short.']);

    addAlwaysAiRule($propertyVersion, 'Our own refund wording.', 1)->update(['key' => $key]);

    expect(array_column(app(AiRuleLineBuilder::class)->forProperty($property->fresh()), 'text'))
        ->toBe(['Our own refund wording.', 'Keep replies short.']);
});

test('a rule added as locked after the property\'s version stays From template when it is unlocked', function () {
    $key = (string) Str::uuid();
    $property = Property::factory()->create();
    $template = AiTemplate::factory()->create();
    $takenVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    $lockedVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($lockedVersion, 'Never promise a refund.', 1, locked: true)->update(['key' => $key]);
    $liveTemplateVersion = AiRuleVersion::factory()->forTemplate($template)->published()->create();
    addAlwaysAiRule($liveTemplateVersion, 'Hand over refund questions.', 1)->update(['key' => $key]);
    addAlwaysAiRule($liveTemplateVersion, 'Never locked, so only in Compare.', 2);
    $propertyVersion = AiRuleVersion::factory()->forProperty($property, $takenVersion)->published()->create();
    addAlwaysAiRule($propertyVersion, 'Keep replies short.', 3);

    expect(array_column(app(AiRuleLineBuilder::class)->forProperty($property), 'text'))
        ->toBe(['Hand over refund questions.', 'Keep replies short.'])
        ->and(collect(app(AiTemplateUpdateComparison::class)->changes($propertyVersion)['changes'])->pluck('kind')->all())
        ->toBe([AiRuleUpdateKind::NowUnlocked, AiRuleUpdateKind::New]);
});
