type CaseData = App.Data.AiAssistant.AiTestCaseData;
type Place = App.Data.AiAssistant.AiTestPlaceData;

/** One guest message on the case page. `key` is only for React; "Says one of" always has a row to type in. */
export type TestTurn = {
    key: string;
    message: string;
    judgeRule: string;
    mustUse: string[];
    mustNotUse: string[];
    saysOneOf: string[][];
    neverSays: string[];
};

export type TestCaseForm = {
    name: string;
    group: string;
    place: string;
    teenAgeGroup: boolean;
    maxQuoteRooms: string;
    turns: TestTurn[];
};

export function emptyTurn(): TestTurn {
    return {
        key: crypto.randomUUID(),
        message: '',
        judgeRule: '',
        mustUse: [],
        mustNotUse: [],
        saysOneOf: [[]],
        neverSays: [],
    };
}

export function toForm(testCase: CaseData): TestCaseForm {
    return {
        name: testCase.name,
        group: testCase.group,
        place: testCase.place,
        teenAgeGroup: testCase.teenAgeGroup,
        maxQuoteRooms: testCase.maxQuoteRooms?.toString() ?? '',
        turns: testCase.turns.map((turn) => ({
            ...turn,
            key: crypto.randomUUID(),
            judgeRule: turn.judgeRule ?? '',
            saysOneOf: turn.saysOneOf.length === 0 ? [[]] : turn.saysOneOf,
        })),
    };
}

/** What a save sends. "Says one of" rows with no words are left out. */
export function toPayload(form: TestCaseForm, updatedAt: string | null) {
    return {
        updated_at: updatedAt,
        name: form.name,
        group_name: form.group,
        place: form.place,
        teen_age_group: form.teenAgeGroup,
        max_quote_rooms:
            form.maxQuoteRooms === '' ? null : Number(form.maxQuoteRooms),
        turns: form.turns.map((turn) => ({
            message: turn.message,
            judge_rule: turn.judgeRule,
            must_use: turn.mustUse,
            must_not_use: turn.mustNotUse,
            says_one_of: turn.saysOneOf.filter((words) => words.length > 0),
            never_says: turn.neverSays,
        })),
    };
}

/** Moves the case to another place, and drops the tool checks the AI does not have there: they could never pass. */
export function withPlace(form: TestCaseForm, place: Place): TestCaseForm {
    const has = (tool: string) =>
        place.tools.some((option) => option.value === tool);

    return {
        ...form,
        place: place.value,
        turns: form.turns.map((turn) => ({
            ...turn,
            mustUse: turn.mustUse.filter(has),
            mustNotUse: turn.mustNotUse.filter(has),
        })),
    };
}
