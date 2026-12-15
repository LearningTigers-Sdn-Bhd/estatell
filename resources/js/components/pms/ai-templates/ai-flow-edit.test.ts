import { expect, test } from 'vite-plus/test';
import {
    addAfter,
    addAfterRefusal,
    addRule,
    connect,
    deleteBlock,
    deleteRule,
} from './ai-flow-edit';
import type { EditResult } from './ai-flow-edit';
import { toCanvasRules, toRulePayload } from './ai-rule-payload';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

function block(id: number, kind: string, name: string, x = 0, y = 0) {
    return {
        id,
        kind,
        kindLabel: kind,
        name,
        wording: null,
        tool: null,
        x,
        y,
    };
}

/** ALWAYS 11 → Step 12, and WHEN 1 → IF 2 (yes) → Step 3. */
function rules(): Rule[] {
    return [
        {
            id: 10,
            key: 'always-key',
            trigger: 'always',
            question: null,
            position: 1,
            isLocked: true,
            line: null,
            blocks: [
                block(11, 'always', 'Always', 0, 0),
                block(12, 'step', 'Short replies', 320, 0),
            ],
            arrows: [{ id: 13, fromBlockId: 11, exit: 'next', toBlockId: 12 }],
        },
        {
            id: 20,
            key: 'wedding-key',
            trigger: 'when',
            question: 'asks about weddings',
            position: 2,
            isLocked: false,
            line: null,
            blocks: [
                block(1, 'when', 'Weddings', 0, 120),
                block(2, 'if', '30 days', 320, 120),
                block(3, 'step', 'Hand over', 640, 120),
            ],
            arrows: [
                { id: 31, fromBlockId: 1, exit: 'next', toBlockId: 2 },
                { id: 32, fromBlockId: 2, exit: 'yes', toBlockId: 3 },
            ],
        },
    ];
}

function changed(result: EditResult) {
    if ('refusal' in result) {
        throw new Error(result.refusal);
    }

    return result;
}

test('a new When rule goes last, under the lowest block, and is picked', () => {
    const result = changed(addRule(rules(), 'when', 'new-key'));
    const rule = result.rules[2];

    expect(rule.key).toBe('new-key');
    expect(rule.position).toBe(3);
    expect(rule.trigger).toBe('when');
    expect(rule.blocks).toHaveLength(1);
    expect(rule.blocks[0]).toMatchObject({
        kind: 'when',
        name: 'When the guest',
        x: 0,
        y: 240,
    });
    expect(rule.blocks[0].id).toBeLessThan(0);
    expect(result.pickedBlockId).toBe(rule.blocks[0].id);
});

test('a new Always rule comes with an empty Step, which is picked', () => {
    const result = changed(addRule(rules(), 'always', 'new-key'));
    const rule = result.rules[2];
    const step = rule.blocks.find((candidate) => candidate.kind === 'step')!;

    expect(rule.trigger).toBe('always');
    expect(rule.arrows).toEqual([
        expect.objectContaining({ exit: 'next', toBlockId: step.id }),
    ]);
    expect(result.pickedBlockId).toBe(step.id);
});

test('a block added after an If takes its first free exit, Else', () => {
    const result = changed(addAfter(rules(), 2, 'step'));
    const rule = result.rules[1];
    const added = rule.blocks.at(-1)!;

    expect(added).toMatchObject({ kind: 'step', x: 640, y: 240 });
    expect(rule.arrows.at(-1)).toMatchObject({
        fromBlockId: 2,
        exit: 'else',
        toBlockId: added.id,
    });
});

test('adding after a block needs a picked block with a free exit', () => {
    expect(addAfterRefusal(rules(), null)).toBe('Pick a block first');
    expect(addAfterRefusal(rules(), 11)).toBe('"Always" has no free exit');
    expect(addAfterRefusal(rules(), 1)).toBe('"Weddings" has no free exit');
    expect(addAfterRefusal(rules(), 3)).toBeNull();
});

test('a second arrow into a block adds a Merge in front of it', () => {
    const result = changed(connect(rules(), 2, 'else', 3));
    const rule = result.rules[1];
    const merge = rule.blocks.find((candidate) => candidate.kind === 'merge')!;

    expect(result.notice).toBe(
        'Added a Merge, because a block takes one arrow in.',
    );
    expect(rule.arrows).toEqual(
        expect.arrayContaining([
            expect.objectContaining({
                fromBlockId: 2,
                exit: 'yes',
                toBlockId: merge.id,
            }),
            expect.objectContaining({
                fromBlockId: 2,
                exit: 'else',
                toBlockId: merge.id,
            }),
            expect.objectContaining({
                fromBlockId: merge.id,
                exit: 'next',
                toBlockId: 3,
            }),
        ]),
    );
    expect(rule.arrows.filter((arrow) => arrow.toBlockId === 3)).toHaveLength(
        1,
    );
});

test('a third arrow joins the Merge already there', () => {
    const withMerge = changed(connect(rules(), 2, 'else', 3)).rules;
    const withRule = changed(addRule(withMerge, 'when', 'other-key'));
    const third = changed(addAfter(withRule.rules, 3, 'step'));
    const thirdId = third.pickedBlockId!;
    const joined = changed(connect(third.rules, thirdId, 'next', 3));
    const rule = joined.rules[1];
    const merge = rule.blocks.find((candidate) => candidate.kind === 'merge')!;

    expect(
        rule.blocks.filter((candidate) => candidate.kind === 'merge'),
    ).toHaveLength(1);
    expect(rule.arrows).toEqual(
        expect.arrayContaining([
            expect.objectContaining({
                fromBlockId: thirdId,
                toBlockId: merge.id,
            }),
        ]),
    );
    expect(joined.notice).toBeUndefined();
});

test('an arrow to another rule, to itself or to a rule start is refused', () => {
    expect(connect(rules(), 3, 'next', 11)).toEqual({
        refusal:
            'Arrows stay inside one rule. Add the block to this rule instead.',
    });
    expect(connect(rules(), 3, 'next', 3)).toEqual({
        refusal: 'A block cannot point to itself.',
    });
    expect(connect(rules(), 3, 'next', 1)).toEqual({
        refusal: '"Weddings" starts a rule, so no arrow can point to it.',
    });
    expect(connect(rules(), 3, 'next', 12)).toEqual({
        refusal:
            'Arrows stay inside one rule. Add the block to this rule instead.',
    });
});

test('an arrow drawn from a used exit moves it', () => {
    const rule = changed(connect(rules(), 2, 'yes', 3)).rules[1];

    expect(
        rule.arrows.filter(
            (arrow) => arrow.fromBlockId === 2 && arrow.exit === 'yes',
        ),
    ).toHaveLength(1);
});

test('deleting a block takes its arrows with it, and deleting a rule removes all of it', () => {
    const afterBlock = deleteBlock(rules(), 2)[1];

    expect(afterBlock.blocks.map((candidate) => candidate.id)).toEqual([1, 3]);
    expect(afterBlock.arrows).toEqual([]);
    expect(deleteRule(rules(), 'wedding-key').map((rule) => rule.key)).toEqual([
        'always-key',
    ]);
});

test('the start box is drawn from the trigger and left out of the payload', () => {
    const [rule] = toCanvasRules([
        {
            id: 5,
            key: 'parking-key',
            trigger: 'when',
            question: 'asks about parking',
            position: 1,
            isLocked: false,
            line: null,
            blocks: [block(6, 'step', 'Free parking', 320, 0)],
            arrows: [{ id: 7, fromBlockId: null, exit: 'start', toBlockId: 6 }],
        },
    ]);
    const start = rule.blocks.find((candidate) => candidate.kind === 'when')!;

    expect(start).toMatchObject({ wording: 'asks about parking', x: 0, y: 0 });
    expect(rule.arrows).toEqual([
        expect.objectContaining({ fromBlockId: start.id, toBlockId: 6 }),
    ]);
    expect(toRulePayload(rule)).toMatchObject({
        trigger: 'when',
        question: 'asks about parking',
        blocks: [expect.objectContaining({ ref: '6', kind: 'step' })],
        arrows: [{ from: null, exit: 'start', to: '6' }],
    });
});
