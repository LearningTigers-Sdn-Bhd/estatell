import { expect, test } from 'vite-plus/test';
import { groupTurns } from './ai-test-chat-turns';

const line = (
    kind: App.Enums.AiTestLineKind,
    text: string,
    passed: boolean | null = null,
) => ({ kind, text, passed });

test('each guest message gets its tools, reply and checks, failed checks first', () => {
    expect(
        groupTurns([
            line('guest', 'Hi'),
            line('reply', 'Hello.'),
            line('guest', 'A room?'),
            line('tool', 'Check rooms and prices'),
            line('reply', 'RM 200'),
            line('check', 'Used a tool', true),
            line('check', 'Does not say "RM 100"', false),
        ]),
    ).toEqual([
        { guest: 'Hi', tools: [], reply: 'Hello.', checks: [] },
        {
            guest: 'A room?',
            tools: ['Check rooms and prices'],
            reply: 'RM 200',
            checks: [
                { text: 'Does not say "RM 100"', passed: false },
                { text: 'Used a tool', passed: true },
            ],
        },
    ]);
});

test('a message the AI did not answer has no reply', () => {
    expect(groupTurns([line('guest', 'Hi')])[0].reply).toBeNull();
});
