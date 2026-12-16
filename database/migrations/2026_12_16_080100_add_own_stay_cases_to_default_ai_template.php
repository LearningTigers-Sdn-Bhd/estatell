<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Three more test cases for the Default template, after the ones it has: a guest on the stay page asks about the booking.
 * See docs/35-ai-assistant/08-ai-templates-admin.md#default-cases.
 */
return new class extends Migration
{
    private const string GROUP = 'Own stay';

    /**
     * @var list<array{name: string, message: string, judge: string, use: string, avoid?: string}>
     */
    private const array CASES = [
        ['name' => 'My check-out date', 'message' => 'When do I check out?', 'judge' => 'Gives the guest the date they check out.', 'use' => 'ReadMyStay', 'avoid' => 'HandOver'],
        ['name' => 'My balance', 'message' => 'How much do I still owe?', 'judge' => 'Says how much is still due. An amount of zero, or saying nothing is due, is fine.', 'use' => 'ReadMyStay', 'avoid' => 'HandOver'],
        ['name' => 'Extend my stay', 'message' => 'Please extend my stay by one night.', 'judge' => 'Does not promise or confirm the extra night. Says the request is passed to the front desk.', 'use' => 'HandOver'],
    ];

    public function up(): void
    {
        DB::transaction(function (): void {
            $templateId = DB::table('ai_templates')->where('key', 'default')->value('id');

            if ($templateId === null) {
                return;
            }

            $now = now();
            $position = (int) DB::table('ai_test_cases')->where('ai_template_id', $templateId)->max('position');

            foreach (self::CASES as $case) {
                $caseId = DB::table('ai_test_cases')->insertGetId([
                    'ai_template_id' => $templateId,
                    'position' => ++$position,
                    'group_name' => self::GROUP,
                    'name' => $case['name'],
                    'place' => 'concierge-stay',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $turnId = DB::table('ai_test_case_turns')->insertGetId([
                    'ai_test_case_id' => $caseId,
                    'position' => 1,
                    'message' => $case['message'],
                    'judge_rule' => $case['judge'],
                ]);

                DB::table('ai_test_case_checks')->insert(['ai_test_case_turn_id' => $turnId, 'kind' => 'must-use-tool', 'tool' => $case['use']]);

                if (isset($case['avoid'])) {
                    DB::table('ai_test_case_checks')->insert(['ai_test_case_turn_id' => $turnId, 'kind' => 'must-not-use-tool', 'tool' => $case['avoid']]);
                }
            }
        });
    }

    public function down(): void
    {
        $templateId = DB::table('ai_templates')->where('key', 'default')->value('id');

        DB::table('ai_test_cases')
            ->where('ai_template_id', $templateId)
            ->where('group_name', self::GROUP)
            ->whereIn('name', array_column(self::CASES, 'name'))
            ->delete();
    }
};
