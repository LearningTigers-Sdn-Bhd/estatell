import { expect, test } from 'vite-plus/test';
import {
    addAfter,
    addAfterRefusal,
    addRule,
    changeTool,
    connect,
    deleteArrow,
    deleteBlock,
    deleteRule,
    editableRules,
    firstBlockKinds,
    frozenRefusal,
    frozenRefusalText,
    needToolDetails,
    ruleDeletedWith,
} from './ai-flow-edit';
import type { EditResult, Picked } from './ai-flow-edit';
import { blockExits } from './ai-flow-blocks';
import {
    addSpots,
    questionSpot,
    ruleLabel,
    triggerMiddles,
} from './ai-flow-triggers';
import { toRulePayload } from './ai-rule-payload';

type Rule = App.Data.AiAssistant.AiRuleCanvasData;

function block(id: number, kind: string, name: string, x = 0, y = 0) {
    return {
        id,
        kind,
        kindLabel: kind,
        name,
        wording: null,
        tool: null as string | null,
        needs: [] as string[],
        exits: blockExits.get(kind) ?? [],
        x,
        y,
    };
}

/** ALWAYS → Step 12, and WHEN → IF 2 (yes) → Step 3. */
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
            source: null,
            sourceDescription: null,
            blocks: [block(12, 'step', 'Short replies', 360, 150)],
            arrows: [
                { id: 13, fromBlockId: null, exit: 'start', toBlockId: 12 },
            ],
        },
        {
            id: 20,
            key: 'wedding-key',
            trigger: 'when',
            question: 'asks about weddings',
            position: 2,
            isLocked: false,
            line: null,
            source: null,
            sourceDescription: null,
            blocks: [
                block(2, 'if', '30 days', 360, 450),
                block(3, 'step', 'Hand over', 720, 450),
            ],
            arrows: [
                { id: 31, fromBlockId: null, exit: 'start', toBlockId: 2 },
                { id: 32, fromBlockId: 2, exit: 'yes', toBlockId: 3 },
            ],
        },
    ];
}

const pickBlock = (blockId: number): Picked => ({ type: 'block', blockId });

const pickRule = (ruleKey: string | null): Picked => ({
    type: 'trigger',
    trigger: 'when',
    ruleKey,
});

function changed(result: EditResult) {
    if ('refusal' in result) {
        throw new Error(result.refusal);
    }

    return result;
}

test('a new When rule goes last, without a block, and its row is picked', () => {
    const result = changed(addRule(rules(), 'when', 'new-key', null));
    const rule = result.rules[2];

    expect(rule).toMatchObject({
        key: 'new-key',
        trigger: 'when',
        question: null,
    });
    expect(rule.blocks).toEqual([]);
    expect(rule.arrows).toEqual([]);
    expect(addSpots(result.rules).steps).toEqual({
        'new-key': { x: 360, y: 600 },
    });
    expect(result.picked).toEqual(pickRule('new-key'));
});

test('any kind but a Merge can be the first block of a rule', () => {
    expect(firstBlockKinds).toEqual(['step', 'need', 'if', 'tool']);

    const asked = changed(addRule(rules(), 'when', 'new-key', null));
    const result = changed(addAfter(asked.rules, asked.picked!, 'tool'));
    const [tool] = result.rules[2].blocks;

    expect(tool).toMatchObject({ kind: 'tool', x: 360, y: 600 });
    expect(result.rules[2].arrows).toEqual([
        expect.objectContaining({
            fromBlockId: null,
            exit: 'start',
            toBlockId: tool.id,
        }),
    ]);
    expect(result.picked).toEqual(pickBlock(tool.id));
});

test('a new Always rule starts with the picked kind, and the When rules move down to keep the groups apart', () => {
    const result = changed(addRule(rules(), 'always', 'new-key', 'need'));
    const [need] = result.rules[2].blocks;

    expect(result.picked).toEqual(pickBlock(need.id));
    expect(need).toMatchObject({ kind: 'need', x: 360, y: 300 });
    expect(result.rules[1].blocks.map((candidate) => candidate.y)).toEqual([
        600, 600,
    ]);
    expect(addSpots(result.rules)).toMatchObject({
        always: { y: 450 },
        when: { y: 750 },
    });
});

test('a block added after an If takes its first free exit, Else', () => {
    const result = changed(addAfter(rules(), pickBlock(2), 'step'));
    const rule = result.rules[1];
    const added = rule.blocks.at(-1)!;

    expect(added).toMatchObject({ kind: 'step', x: 720, y: 600 });
    expect(rule.arrows.at(-1)).toMatchObject({
        fromBlockId: 2,
        exit: 'else',
        toBlockId: added.id,
    });
});

test('adding needs a picked block or rule with a free exit', () => {
    expect(addAfterRefusal(rules(), null)).toBe('Pick a block first');
    expect(addAfterRefusal(rules(), pickRule(null))).toBe('Pick a block first');
    expect(addAfterRefusal(rules(), pickRule('wedding-key'))).toBe(
        '"asks about weddings" has no free exit',
    );
    expect(addAfterRefusal(rules(), pickBlock(12))).toBeNull();
});

test('a rule that lost its first block gets a new one from its row', () => {
    const without = deleteBlock(rules(), 2);

    expect(without[1].blocks.map((candidate) => candidate.id)).toEqual([3]);

    const result = changed(addAfter(without, pickRule('wedding-key'), 'if'));
    const added = result.rules[1].blocks.at(-1)!;

    expect(added.kind).toBe('if');
    expect(result.rules[1].arrows).toEqual([
        expect.objectContaining({
            fromBlockId: null,
            exit: 'start',
            toBlockId: added.id,
        }),
    ]);
    expect(result.picked).toEqual(pickBlock(added.id));
});

test('a second arrow into a block adds a Merge in front of it', () => {
    const result = changed(connect(rules(), { blockId: 2, exit: 'else' }, 3));
    const rule = result.rules[1];
    const merge = rule.blocks.find((candidate) => candidate.kind === 'merge')!;

    expect(result.notice).toContain('Merge');
    expect(
        rule.arrows.map((arrow) => [
            arrow.fromBlockId,
            arrow.exit,
            arrow.toBlockId,
        ]),
    ).toEqual([
        [null, 'start', 2],
        [2, 'yes', merge.id],
        [2, 'else', merge.id],
        [merge.id, 'next', 3],
    ]);

    const ids = [rule.id, ...rule.blocks, ...rule.arrows].map((item) =>
        typeof item === 'number' ? item : item.id,
    );
    expect(new Set(ids).size).toBe(ids.length);
});

test('a third arrow joins the Merge already there', () => {
    const withMerge = changed(
        connect(rules(), { blockId: 2, exit: 'else' }, 3),
    ).rules;
    const third = changed(addAfter(withMerge, pickBlock(3), 'step'));
    const thirdId = third.rules[1].blocks.at(-1)!.id;
    const joined = changed(
        connect(third.rules, { blockId: thirdId, exit: 'next' }, 3),
    );
    const rule = joined.rules[1];
    const merges = rule.blocks.filter(
        (candidate) => candidate.kind === 'merge',
    );

    expect(merges).toHaveLength(1);
    expect(
        rule.arrows.filter((arrow) => arrow.toBlockId === merges[0].id),
    ).toHaveLength(3);
});

test('an arrow to another rule or to itself is refused', () => {
    const refusal =
        'Arrows stay inside one rule. Add the block to this rule instead.';

    expect(connect(rules(), { blockId: 3, exit: 'next' }, 12)).toEqual({
        refusal,
    });
    expect(connect(rules(), { trigger: 'when' }, 12)).toEqual({
        refusal:
            '"Short replies" is in a rule of Always. Draw its arrow from Always.',
    });
    expect(connect(rules(), { blockId: 3, exit: 'next' }, 3)).toEqual({
        refusal: 'A block cannot point to itself.',
    });
});

test('an arrow drawn from a used exit moves it, also from a trigger', () => {
    const freed = deleteArrow(rules(), 32);
    const result = changed(connect(freed, { trigger: 'when' }, 3));

    expect(result.rules[1].arrows).toEqual([
        expect.objectContaining({
            fromBlockId: null,
            exit: 'start',
            toBlockId: 3,
        }),
    ]);
});

test('an arrow from a question stays inside its own rule and moves its first arrow', () => {
    const start = { ruleKey: 'wedding-key' };
    const before = rules();

    expect(connect(before, start, 12)).toEqual({
        refusal:
            'Arrows stay inside one rule. Add the block to this rule instead.',
    });
    expect(changed(connect(before, start, 2)).rules).toBe(before);
    expect(
        changed(connect(deleteArrow(before, 32), start, 3)).rules[1].arrows,
    ).toEqual([
        expect.objectContaining({
            fromBlockId: null,
            exit: 'start',
            toBlockId: 3,
        }),
    ]);
    expect(connect(before, { trigger: 'always' }, 2)).toEqual({
        refusal:
            '"30 days" is in a rule of When. Draw its arrow from its question.',
    });
});

test('a question is level with its first block, and never covers one moved left', () => {
    expect(questionSpot({ x: 360, y: 450 })).toEqual({ x: 40, y: 450 });
    expect(questionSpot({ x: 900, y: 450 })).toEqual({ x: 40, y: 450 });
    expect(questionSpot({ x: 100, y: 450 })).toEqual({ x: -220, y: 450 });
    expect(addSpots(rules()).when.x).toBe(40);
});

test('an arrow from a trigger to a first block changes nothing', () => {
    const before = rules();

    expect(changed(connect(before, { trigger: 'when' }, 2)).rules).toBe(before);
});

test('each trigger has an add box under its rules, and one of its own before it has a rule', () => {
    expect(addSpots(rules())).toMatchObject({
        always: { y: 300 },
        when: { y: 600 },
    });
    expect(addSpots(rules().slice(0, 1))).toMatchObject({
        always: { y: 300 },
        when: { y: 450 },
    });
    expect(addSpots([])).toMatchObject({
        always: { y: 150 },
        when: { y: 300 },
    });
});

test('an add box goes under every block when its spot is taken', () => {
    const [always, when] = rules();
    const moved = {
        ...when,
        blocks: when.blocks.map((candidate) => ({ ...candidate, y: 300 })),
    };

    expect(addSpots([always, moved])).toMatchObject({
        always: { y: 450 },
        when: { y: 600 },
    });
});

test('a rule without a first block keeps its own row, above the add box', () => {
    const without = deleteBlock(rules(), 2);
    const spots = addSpots(without);

    expect(spots.steps).toEqual({ 'wedding-key': { x: 360, y: 600 } });
    expect(spots.when.y).toBe(750);

    const result = changed(addAfter(without, pickRule('wedding-key'), 'step'));

    expect(result.rules[1].blocks.at(-1)).toMatchObject({ x: 360, y: 600 });
    expect(addSpots(result.rules).steps).toEqual({});
});

test('an Always rule without a first block moves the When rules down to keep its row', () => {
    const [always, when] = rules();
    const longer = changed(
        addAfter([always, when], pickBlock(12), 'step'),
    ).rules;
    const without = deleteBlock(longer, 12);

    expect(addSpots(without)).toMatchObject({
        steps: { 'always-key': { y: 300 } },
        always: { y: 450 },
        when: { y: 750 },
    });
    expect(without[1].blocks.map((candidate) => candidate.y)).toEqual([
        600, 600,
    ]);
});

test('a rule goes with its only block, unless it has a question to keep', () => {
    const asking = changed(addRule(rules(), 'when', 'new-key', 'step')).rules;
    const step = asking[2].blocks[0].id;
    const typed = asking.map((rule) =>
        rule.key === 'new-key'
            ? { ...rule, question: 'asks about parking' }
            : rule,
    );

    expect(ruleDeletedWith(rules(), 12)?.key).toBe('always-key');
    expect(ruleDeletedWith(asking, step)?.key).toBe('new-key');
    expect(ruleDeletedWith(typed, step)).toBeNull();
    expect(ruleDeletedWith(rules(), 2)).toBeNull();
});

test('each trigger box is level with the middle of its rules and its add box', () => {
    expect(triggerMiddles(rules())).toEqual({ always: 285, when: 585 });
    expect(triggerMiddles([])).toEqual({ always: 210, when: 360 });
});

test('deleting a block keeps its rule, and deleting a rule removes all of it', () => {
    const [always] = deleteBlock(rules(), 12);

    expect(always.blocks).toEqual([]);
    expect(always.arrows).toEqual([]);
    expect(ruleLabel(always)).toBe('New rule');
    expect(deleteRule(rules(), 'wedding-key').map((rule) => rule.key)).toEqual([
        'always-key',
    ]);
});

test('a rule is called by its question, or the first block of an Always rule', () => {
    expect(rules().map(ruleLabel)).toEqual([
        'Short replies',
        'asks about weddings',
    ]);
});

test('the payload keeps the arrow from the trigger without a block', () => {
    expect(toRulePayload(rules()[1])).toMatchObject({
        trigger: 'when',
        question: 'asks about weddings',
        arrows: [
            { from: null, exit: 'start', to: '2' },
            { from: '2', exit: 'yes', to: '3' },
        ],
    });
});

const tools: App.Data.AiAssistant.AiToolOptionData[] = [
    {
        value: 'CheckRoomsAndPrices',
        label: 'Check rooms and prices',
        summary: 'Finds rooms.',
        places: ['Concierge lobby'],
        exits: ['found', 'none'],
        guestNeeds: [
            'the arrival date',
            'the departure date',
            'the number of adults',
        ],
    },
    {
        value: 'HandOver',
        label: 'Hand over',
        summary: 'Passes the chat on.',
        places: ['Concierge lobby'],
        exits: ['next'],
        guestNeeds: [],
    },
];

/** WHEN → TOOL 4 (found → Step 5, none → Step 6). */
function toolRules(): Rule[] {
    const rule = rules()[1];

    return [
        {
            ...rule,
            blocks: [
                {
                    ...block(4, 'tool', 'New tool'),
                    tool: 'CheckRoomsAndPrices',
                },
                block(5, 'step', 'Offer rooms'),
                block(6, 'step', 'Say sorry'),
            ],
            arrows: [
                { id: 41, fromBlockId: null, exit: 'start', toBlockId: 4 },
                { id: 42, fromBlockId: 4, exit: 'found', toBlockId: 5 },
                { id: 43, fromBlockId: 4, exit: 'none', toBlockId: 6 },
            ],
        },
    ];
}

test('a TOOL is added with Found and None, and adds after it on Found first', () => {
    const added = changed(addAfter(rules(), pickBlock(3), 'tool'));
    const tool = added.rules[1].blocks.at(-1)!;

    expect(tool).toMatchObject({
        kind: 'tool',
        name: 'New tool',
        tool: null,
        exits: ['found', 'none'],
    });

    const next = changed(addAfter(added.rules, pickBlock(tool.id), 'step'));

    expect(next.rules[1].arrows.at(-1)).toMatchObject({
        fromBlockId: tool.id,
        exit: 'found',
    });
});

test('changing to a one-exit tool keeps Found as Next and removes None, with a notice', () => {
    const result = changed(changeTool(toolRules(), 4, tools[1], tools));
    const [rule] = result.rules;

    expect(rule.blocks[0]).toMatchObject({
        tool: 'HandOver',
        exits: ['next'],
        name: 'Hand over',
    });
    expect(
        rule.arrows.map((arrow) => [
            arrow.fromBlockId,
            arrow.exit,
            arrow.toBlockId,
        ]),
    ).toEqual([
        [null, 'start', 4],
        [4, 'next', 5],
    ]);
    expect(result.notice).toBe(
        'Removed the None arrow, because Hand over has one exit.',
    );
});

test('changing back to a two-exit tool turns Next into Found and removes nothing', () => {
    const handOver = changed(changeTool(toolRules(), 4, tools[1], tools)).rules;
    const result = changed(changeTool(handOver, 4, tools[0], tools));

    expect(result.rules[0].blocks[0]).toMatchObject({
        tool: 'CheckRoomsAndPrices',
        exits: ['found', 'none'],
        name: 'Check rooms and prices',
    });
    expect(
        result.rules[0].arrows.find((arrow) => arrow.fromBlockId === 4)?.exit,
    ).toBe('found');
    expect(result.notice).toBeUndefined();
});

test('a block the admin renamed keeps its name when the tool changes', () => {
    const renamed = toolRules();
    renamed[0].blocks[0].name = 'Look for rooms';

    expect(
        changed(changeTool(renamed, 4, tools[1], tools)).rules[0].blocks[0]
            .name,
    ).toBe('Look for rooms');
});

test('a Need is added with one exit and no details of its own', () => {
    const result = changed(addAfter(rules(), pickBlock(3), 'need'));
    const added = result.rules[1].blocks.at(-1)!;

    expect(added).toMatchObject({
        kind: 'need',
        name: 'New need',
        needs: [],
        exits: ['next'],
    });
});

test('a Need shows the details of the tool right after it, and none with another block between', () => {
    const need = { ...block(6, 'need', 'Ask first'), needs: ['a pet'] };
    const check = {
        ...block(7, 'tool', 'Check rooms'),
        tool: 'CheckRoomsAndPrices',
    };
    const step = block(8, 'step', 'Greet');
    const rule: Rule = {
        ...rules()[1],
        blocks: [need, check, step],
        arrows: [
            { id: 61, fromBlockId: null, exit: 'start', toBlockId: 6 },
            { id: 62, fromBlockId: 6, exit: 'next', toBlockId: 7 },
        ],
    };

    expect(needToolDetails(rule, need, tools)).toEqual({
        tool: tools[0],
        details: [
            'the arrival date',
            'the departure date',
            'the number of adults',
        ],
    });

    const between: Rule = {
        ...rule,
        arrows: [
            { id: 61, fromBlockId: null, exit: 'start', toBlockId: 6 },
            { id: 62, fromBlockId: 6, exit: 'next', toBlockId: 8 },
            { id: 63, fromBlockId: 8, exit: 'next', toBlockId: 7 },
        ],
    };

    expect(needToolDetails(between, need, tools)).toEqual({
        tool: null,
        details: [],
    });
});

test("the payload sends a Need block's own details, and no details for other blocks", () => {
    const rule: Rule = {
        ...rules()[1],
        blocks: [
            { ...block(6, 'need', 'Ask first'), needs: ['a pet'] },
            block(7, 'step', 'Greet'),
        ],
    };

    expect(toRulePayload(rule).blocks).toMatchObject([
        { ref: '6', needs: ['a pet'] },
        { ref: '7', needs: null },
    ]);
});

test('an edit that touches a frozen rule is refused, and a save leaves the frozen rules out', () => {
    const isFrozen = (rule: Rule) => rule.key === 'always-key';

    expect(frozenRefusal(rules(), isFrozen, { blockIds: [12] })).toBe(
        frozenRefusalText,
    );
    expect(frozenRefusal(rules(), isFrozen, { arrowIds: [13] })).toBe(
        frozenRefusalText,
    );
    expect(frozenRefusal(rules(), isFrozen, { blockIds: [3, 12] })).toBe(
        frozenRefusalText,
    );
    expect(frozenRefusal(rules(), isFrozen, { ruleKeys: ['always-key'] })).toBe(
        frozenRefusalText,
    );
    expect(
        frozenRefusal(rules(), isFrozen, {
            blockIds: [2, 3],
            arrowIds: [32],
            ruleKeys: ['wedding-key', null],
        }),
    ).toBeNull();
    expect(editableRules(rules(), isFrozen).map((rule) => rule.key)).toEqual([
        'wedding-key',
    ]);
});
