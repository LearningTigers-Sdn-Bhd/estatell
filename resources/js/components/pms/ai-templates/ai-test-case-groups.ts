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

export type ResultCounts = {
    passed: number;
    /** Failed or could not run: what Run failed runs again. */
    failed: number;
    /** Waiting or running. */
    open: number;
    notRun: number;
};

/** How the latest result of each case went. */
export function countResults(cases: Row[]): ResultCounts {
    const counts = { passed: 0, failed: 0, open: 0, notRun: 0 };

    for (const { result } of cases) {
        if (result === null) {
            counts.notRun++;
        } else if (result.isOpen) {
            counts.open++;
        } else if (result.needsAttention) {
            counts.failed++;
        } else {
            counts.passed++;
        }
    }

    return counts;
}

/** The groups that start folded: those where every case passed, so nothing new or failed is hidden. */
export function foldedAtFirst(cases: Row[]): string[] {
    return groupCases(cases, '')
        .filter((group) => countResults(group.all).passed === group.all.length)
        .map((group) => group.name);
}
