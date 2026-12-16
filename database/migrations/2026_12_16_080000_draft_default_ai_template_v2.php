<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Default v2 as a draft: the v1 rules that stay ALWAYS, with their keys and words, and the WHEN flows. An admin runs the
 * test cases on it and publishes it. Does nothing when Default already has a draft or a version after v1. The text is a
 * fixed copy, so this migration never changes when the code does. See docs/35-ai-assistant/09-default-v2.md.
 */
return new class extends Migration
{
    /**
     * The v1 rules that stay as they are, by the name of their block.
     *
     * @var list<string>
     */
    private const array ALWAYS = [
        'Only this property',
        'Facts and tools only',
        'Never invent',
        'Never promise',
        'No Wi-Fi password',
        'Short and friendly',
        'Numbered room list',
        'Room sets',
        'Why the stay is worth it',
        'Only the guest\'s message',
    ];

    /**
     * The WHEN rules. `replaces` is the block name of the v1 rule whose key the flow keeps. The first block takes the
     * arrow from the trigger; `exits` names the block each exit leads to.
     *
     * @var list<array{question: string, replaces?: string, blocks: array<string, array{kind: string, name: string, wording?: string, tool?: string, needs?: list<string>, column: int, row: int, exits?: array<string, string>}>}>
     */
    private const array FLOWS = [
        [
            'question' => 'asks for a room to stay in, its price or free dates',
            'blocks' => [
                'need' => ['kind' => 'need', 'name' => 'Dates and guests', 'needs' => ['the age of each child, if children are coming'], 'column' => 0, 'row' => 0, 'exits' => ['next' => 'check']],
                'check' => ['kind' => 'tool', 'name' => 'Check rooms', 'tool' => 'CheckRoomsAndPrices', 'column' => 1, 'row' => 0, 'exits' => ['found' => 'offer', 'none' => 'other']],
                'offer' => ['kind' => 'step', 'name' => 'Offer the rooms', 'wording' => 'offer what it returns and ask which one they want', 'column' => 2, 'row' => 0],
                'other' => ['kind' => 'step', 'name' => 'No room is free', 'wording' => 'follow its note: suggest other dates, or hand over', 'column' => 2, 'row' => 1],
            ],
        ],
        [
            'question' => 'chooses a room and plan that has no link yet',
            'blocks' => [
                'need' => ['kind' => 'need', 'name' => 'What to book', 'needs' => ['the room and plan'], 'column' => 0, 'row' => 0, 'exits' => ['next' => 'send']],
                'send' => ['kind' => 'tool', 'name' => 'Send the link', 'tool' => 'SendQuoteLink', 'column' => 1, 'row' => 0, 'exits' => ['next' => 'say']],
                'say' => ['kind' => 'step', 'name' => 'The link is ready', 'wording' => 'say the link is ready, with its room, plan and dates, and that nothing is booked until they book on it', 'column' => 2, 'row' => 0],
            ],
        ],
        [
            'question' => 'changes the dates, the party or the room of a link you sent',
            'replaces' => 'A quote link is not a booking',
            'blocks' => [
                'search' => ['kind' => 'step', 'name' => 'A quote link is not a booking', 'wording' => 'treat it as a new search, because a quote link is not a booking', 'column' => 0, 'row' => 0, 'exits' => ['next' => 'check']],
                'check' => ['kind' => 'tool', 'name' => 'Check rooms again', 'tool' => 'CheckRoomsAndPrices', 'column' => 1, 'row' => 0, 'exits' => ['found' => 'confirm', 'none' => 'other']],
                'confirm' => ['kind' => 'step', 'name' => 'Ask to confirm', 'wording' => 'ask them to confirm before you send a new link', 'column' => 2, 'row' => 0],
                'other' => ['kind' => 'step', 'name' => 'Not free', 'wording' => 'say so and suggest other dates', 'column' => 2, 'row' => 1],
            ],
        ],
        [
            'question' => 'asks to cancel, change or refund a stay that is already booked',
            'blocks' => [
                'hand-over' => ['kind' => 'tool', 'name' => 'Hand over', 'tool' => 'HandOver', 'column' => 0, 'row' => 0, 'exits' => ['next' => 'message']],
                'message' => ['kind' => 'step', 'name' => 'Handover message', 'wording' => 'send only the handover message, worded as a local front desk would say it', 'column' => 1, 'row' => 0],
            ],
        ],
        [
            'question' => 'asks about their own booking or bill',
            'blocks' => [
                'read' => ['kind' => 'tool', 'name' => 'Read the stay', 'tool' => 'ReadMyStay', 'column' => 0, 'row' => 0, 'exits' => ['found' => 'answer', 'none' => 'hand-over']],
                'answer' => ['kind' => 'step', 'name' => 'Answer from the stay', 'wording' => 'answer only from what it returns', 'column' => 1, 'row' => 0],
                'hand-over' => ['kind' => 'tool', 'name' => 'Hand over', 'tool' => 'HandOver', 'column' => 1, 'row' => 1],
            ],
        ],
        [
            'question' => 'asks for cleaning, towels or a repair, or makes a complaint',
            'blocks' => [
                'repeat' => ['kind' => 'step', 'name' => 'Repeat the request', 'wording' => 'repeat the request in one short sentence and ask for a yes', 'column' => 0, 'row' => 0, 'exits' => ['next' => 'yes']],
                'yes' => ['kind' => 'if', 'name' => 'They say yes', 'wording' => 'they say yes', 'column' => 1, 'row' => 0, 'exits' => ['yes' => 'send']],
                'send' => ['kind' => 'tool', 'name' => 'Send the request', 'tool' => 'MakeGuestRequest', 'column' => 2, 'row' => 0, 'exits' => ['found' => 'sent', 'none' => 'refused']],
                'sent' => ['kind' => 'step', 'name' => 'Sent', 'wording' => 'say it was sent', 'column' => 3, 'row' => 0],
                'refused' => ['kind' => 'step', 'name' => 'Not sent', 'wording' => 'tell them what its note says', 'column' => 3, 'row' => 1],
            ],
        ],
        [
            'question' => 'asks a broad question, such as what to know before booking',
            'replaces' => 'Broad questions',
            'blocks' => [
                'sum-up' => ['kind' => 'step', 'name' => 'Broad questions', 'wording' => 'sum up the key facts (times, deposit, house rules) instead of handing over', 'column' => 0, 'row' => 0],
            ],
        ],
    ];

    /** The canvas's first column, and the space between columns and rows. */
    private const int LEFT = 360;

    private const int COLUMN = 360;

    private const int ROW = 150;

    public function up(): void
    {
        DB::transaction(function (): void {
            $templateId = DB::table('ai_templates')->where('key', 'default')->value('id');
            $versions = DB::table('ai_rule_versions')->where('ai_template_id', $templateId)->get(['id', 'number']);

            if ($templateId === null || $versions->count() !== 1 || $versions->first()->number !== 1) {
                return;
            }

            $v1Rules = DB::table('ai_rules')
                ->join('ai_rule_blocks', 'ai_rule_blocks.ai_rule_id', '=', 'ai_rules.id')
                ->where('ai_rules.ai_rule_version_id', $versions->first()->id)
                ->get(['ai_rules.key', 'ai_rules.is_locked', 'ai_rule_blocks.name', 'ai_rule_blocks.wording'])
                ->keyBy('name');

            $now = now();
            $draftId = DB::table('ai_rule_versions')->insertGetId(['ai_template_id' => $templateId, 'created_at' => $now, 'updated_at' => $now]);
            $position = 0;

            foreach (self::ALWAYS as $name) {
                $rule = $v1Rules[$name];
                $ruleId = $this->addRule($draftId, ++$position, $rule->key, $rule->is_locked);
                $this->addBlocks($ruleId, ['step' => ['kind' => 'step', 'name' => $name, 'wording' => $rule->wording, 'column' => 0, 'row' => 0]], $position);
            }

            // One empty row stays free for the canvas's add box of ALWAYS.
            $row = $position + 2;

            foreach (self::FLOWS as $flow) {
                $key = isset($flow['replaces']) ? $v1Rules[$flow['replaces']]->key : (string) Str::uuid();
                $ruleId = $this->addRule($draftId, ++$position, $key, false, $flow['question']);
                $this->addBlocks($ruleId, $flow['blocks'], $row);
                $row += max(array_column($flow['blocks'], 'row')) + 1;
            }
        });
    }

    public function down(): void
    {
        $templateId = DB::table('ai_templates')->where('key', 'default')->value('id');

        DB::table('ai_rule_versions')->where('ai_template_id', $templateId)->whereNull('number')->delete();
    }

    private function addRule(int $versionId, int $position, string $key, bool $locked, ?string $question = null): int
    {
        return DB::table('ai_rules')->insertGetId([
            'ai_rule_version_id' => $versionId,
            'key' => $key,
            'trigger' => $question === null ? 'always' : 'when',
            'question' => $question,
            'position' => $position,
            'is_locked' => $locked,
        ]);
    }

    /**
     * @param  array<string, array{kind: string, name: string, wording?: string, tool?: string, needs?: list<string>, column: int, row: int, exits?: array<string, string>}>  $blocks
     */
    private function addBlocks(int $ruleId, array $blocks, int $firstRow): void
    {
        $ids = [];

        foreach ($blocks as $ref => $block) {
            $ids[$ref] = DB::table('ai_rule_blocks')->insertGetId([
                'ai_rule_id' => $ruleId,
                'kind' => $block['kind'],
                'name' => $block['name'],
                'wording' => $block['wording'] ?? null,
                'tool' => $block['tool'] ?? null,
                'x' => self::LEFT + self::COLUMN * $block['column'],
                'y' => self::ROW * ($firstRow + $block['row']),
            ]);

            foreach ($block['needs'] ?? [] as $index => $wording) {
                DB::table('ai_rule_block_needs')->insert(['ai_rule_block_id' => $ids[$ref], 'position' => $index + 1, 'wording' => $wording]);
            }
        }

        $this->addArrow($ruleId, null, 'start', $ids[array_key_first($ids)]);

        foreach ($blocks as $ref => $block) {
            foreach ($block['exits'] ?? [] as $exit => $to) {
                $this->addArrow($ruleId, $ids[$ref], $exit, $ids[$to]);
            }
        }
    }

    private function addArrow(int $ruleId, ?int $fromBlockId, string $exit, int $toBlockId): void
    {
        DB::table('ai_rule_connections')->insert(['ai_rule_id' => $ruleId, 'from_block_id' => $fromBlockId, 'exit' => $exit, 'to_block_id' => $toBlockId]);
    }
};
