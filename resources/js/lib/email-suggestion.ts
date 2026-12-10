/**
 * The quiet "Did you mean …?" hint under a guest email field. It never blocks: staff can always save what they typed.
 * Only a short list of common mail domains is checked, by edit distance with swapped letters counted as one edit.
 * See docs/38-guest-emails/08-deliverability.md#address-check.
 */
export const commonEmailDomains = [
    'gmail.com',
    'googlemail.com',
    'yahoo.com',
    'yahoo.com.my',
    'yahoo.co.uk',
    'yahoo.co.jp',
    'ymail.com',
    'hotmail.com',
    'hotmail.my',
    'hotmail.co.uk',
    'outlook.com',
    'outlook.my',
    'live.com',
    'live.com.my',
    'msn.com',
    'icloud.com',
    'me.com',
    'aol.com',
    'proton.me',
    'protonmail.com',
    'qq.com',
    '163.com',
    'naver.com',
    'streamyx.com',
] as const;

/** Edit distance where a swap of two next letters ("gmial") counts as one edit. */
function editDistance(a: string, b: string): number {
    const rows = Array.from({ length: a.length + 1 }, (_, i) =>
        Array.from({ length: b.length + 1 }, (_, j) =>
            i === 0 ? j : j === 0 ? i : 0,
        ),
    );

    for (let i = 1; i <= a.length; i++) {
        for (let j = 1; j <= b.length; j++) {
            const cost = a[i - 1] === b[j - 1] ? 0 : 1;
            rows[i][j] = Math.min(
                rows[i - 1][j] + 1,
                rows[i][j - 1] + 1,
                rows[i - 1][j - 1] + cost,
            );

            if (
                i > 1 &&
                j > 1 &&
                a[i - 1] === b[j - 2] &&
                a[i - 2] === b[j - 1]
            ) {
                rows[i][j] = Math.min(rows[i][j], rows[i - 2][j - 2] + 1);
            }
        }
    }

    return rows[a.length][b.length];
}

/**
 * The address with its domain corrected, when the domain looks like a misspelt common one. Null when it already is
 * a common domain, is still being typed (a start of one), or is not close to any.
 */
export function suggestEmail(email: string): string | null {
    const trimmed = email.trim();
    const at = trimmed.lastIndexOf('@');

    if (at < 1) {
        return null;
    }

    const domain = trimmed.slice(at + 1).toLowerCase();

    if (
        !domain.includes('.') ||
        commonEmailDomains.some((common) => common.startsWith(domain))
    ) {
        return null;
    }

    let best: { domain: string; distance: number } | null = null;

    for (const common of commonEmailDomains) {
        const distance = editDistance(domain, common);
        const allowed = common.length >= 8 ? 2 : 1;

        if (distance <= allowed && (!best || distance < best.distance)) {
            best = { domain: common, distance };
        }
    }

    return best ? `${trimmed.slice(0, at)}@${best.domain}` : null;
}
