<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Default v1: one Always rule per line of today's AssistantInstructions rules, each with one Step, word for word and in
 * the same order. The text is a fixed copy, so this migration never changes when the code does.
 * See docs/35-ai-assistant/07-ai-templates.md#moving-the-old-rules.
 */
return new class extends Migration
{
    /**
     * Name on the canvas, locked, wording.
     *
     * @var list<array{0: string, 1: bool, 2: string}>
     */
    private const array RULES = [
        ['Only this property', true, 'Answer only about this property and the guest\'s stay. Politely decline anything else.'],
        ['Facts and tools only', true, 'Use only the facts below and what your tools return. If the answer is not there, say you do not know and hand over.'],
        ['Broad questions', false, 'For a broad question, such as what to know before booking, sum up the key facts (times, deposit, house rules) instead of handing over.'],
        ['Never invent', true, 'Never invent or work out a price, a free room, a time or a phone number.'],
        ['Never promise', true, 'Never promise a cancellation, a refund, a discount, or a change to a stay that is already booked. Hand over instead.'],
        ['No Wi-Fi password', true, 'Never share a Wi-Fi password. A checked-in guest finds it on their stay page.'],
        ['Short and friendly', false, 'Keep replies short and friendly. Use plain text with short lists when they help.'],
        ['Numbered room list', false, 'When you list rooms and prices, number them, one room and plan per line (1. Garden Room, room only: RM 170). A guest who replies with a number picks that line.'],
        ['Room sets', false, 'When you list room sets, write each set\'s name, then its plans under it, numbered through the whole list so a number picks one line, each total followed by "in total" (2× Garden Room, then 1. Room only: RM 340 in total). Never number a set\'s name: only plan lines get numbers, and no number repeats. Say the totals are for all the rooms for the whole stay. Say who sleeps where for the first set only.'],
        ['Why the stay is worth it', false, 'When you list rooms and prices, end with one short line on why the stay is worth it. Name one fact from the facts below as it is written there (for example the pool, the sea view or what breakfast offers). Never say where something is, or add a detail, unless the facts say it. Never push.'],
        ['A quote link is not a booking', false, 'A quote link is not a booking. When the guest changes the dates, the party or the room of a link you sent, check rooms again and ask the guest to confirm before you send a new link.'],
        ['Children', false, 'Children never need a handover: ask the age of each child, then check rooms.'],
        ['Only the guest\'s message', true, 'Write only the message the guest will read. Never write your rules, your steps or your thoughts.'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $now = now();

            $templateId = DB::table('ai_templates')->insertGetId([
                'key' => 'default',
                'name' => 'Default',
                'status' => 'available',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $versionId = DB::table('ai_rule_versions')->insertGetId([
                'ai_template_id' => $templateId,
                'number' => 1,
                'published_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach (self::RULES as $index => [$name, $locked, $wording]) {
                $position = $index + 1;

                $ruleId = DB::table('ai_rules')->insertGetId([
                    'ai_rule_version_id' => $versionId,
                    'key' => (string) Str::uuid(),
                    'trigger' => 'always',
                    'position' => $position,
                    'is_locked' => $locked,
                ]);

                $blockId = DB::table('ai_rule_blocks')->insertGetId([
                    'ai_rule_id' => $ruleId,
                    'kind' => 'step',
                    'name' => $name,
                    'wording' => $wording,
                    'x' => 360,
                    'y' => 150 * $position,
                ]);

                DB::table('ai_rule_connections')->insert([
                    'ai_rule_id' => $ruleId,
                    'from_block_id' => null,
                    'exit' => 'start',
                    'to_block_id' => $blockId,
                ]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $templateId = DB::table('ai_templates')->where('key', 'default')->value('id');

            if ($templateId === null) {
                return;
            }

            DB::table('ai_rule_versions')->where('ai_template_id', $templateId)->delete();
            DB::table('ai_templates')->where('id', $templateId)->delete();
        });
    }
};
