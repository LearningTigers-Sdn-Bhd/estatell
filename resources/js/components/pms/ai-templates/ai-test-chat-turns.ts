type Line = App.Data.AiAssistant.AiTestChatLineData;

/** One guest message of a played test case with what came back. `reply` is null when the AI did not answer. */
export type ChatTurn = {
    guest: string;
    tools: string[];
    reply: string | null;
    checks: { text: string; passed: boolean }[];
};

/** The lines of one run under the guest message they belong to. Failed checks come first. */
export function groupTurns(lines: Line[]): ChatTurn[] {
    const turns: ChatTurn[] = [];

    for (const line of lines) {
        const turn = turns.at(-1);

        if (line.kind === 'guest') {
            turns.push({
                guest: line.text,
                tools: [],
                reply: null,
                checks: [],
            });
        } else if (line.kind === 'tool') {
            turn?.tools.push(line.text);
        } else if (line.kind === 'reply' && turn) {
            turn.reply = line.text;
        } else if (line.kind === 'check') {
            turn?.checks.push({
                text: line.text,
                passed: line.passed === true,
            });
        }
    }

    for (const turn of turns) {
        turn.checks.sort((a, b) => Number(a.passed) - Number(b.passed));
    }

    return turns;
}
