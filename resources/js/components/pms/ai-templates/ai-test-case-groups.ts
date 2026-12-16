type Row = App.Data.AiAssistant.AiTestCaseRowData;

export type TestCaseGroup = {
    name: string;
    /** Every case of the group, in the admin's order. A move looks at these, also while a search hides some. */
    all: Row[];
    shown: Row[];
};

/** The cases under their group, groups in the order of their first case. A group with no match for the search is left out. */
export function groupCases(cases: Row[], search: string): TestCaseGroup[] {
    const term = search.trim().toLowerCase();
    const groups = new Map<string, TestCaseGroup>();

    for (const testCase of cases) {
        const group = groups.get(testCase.group) ?? {
            name: testCase.group,
            all: [],
            shown: [],
        };

        group.all.push(testCase);

        if (testCase.name.toLowerCase().includes(term)) {
            group.shown.push(testCase);
        }

        groups.set(testCase.group, group);
    }

    return [...groups.values()].filter((group) => group.shown.length > 0);
}
