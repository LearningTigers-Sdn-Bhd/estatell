import { describe, expect, it } from 'vite-plus/test';
import { masterPart } from './collect-rows';

describe('masterPart', () => {
    it.each([
        [
            'takes a rounding up when only that would be left',
            400,
            400.02,
            0.02,
            400.02,
        ],
        [
            'leaves it while another room still owes its share',
            200,
            400.02,
            0.02,
            200,
        ],
        [
            'never passes what the Master owes after a rounding down',
            400,
            399.99,
            -0.01,
            399.99,
        ],
        ['takes the charges when there is no rounding', 200, 400, 0, 200],
        ['takes nothing when no charge is ticked', 0, 0.02, 0.02, 0],
    ])('%s', (_, charges, owed, rounding, expected) => {
        expect(masterPart(charges, owed, rounding)).toBe(expected);
    });
});
