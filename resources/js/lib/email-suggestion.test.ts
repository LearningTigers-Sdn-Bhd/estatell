import { describe, expect, it } from 'vite-plus/test';
import { suggestEmail } from '@/lib/email-suggestion';

describe('suggestEmail', () => {
    it('corrects a misspelt common domain', () => {
        expect(suggestEmail('ali@gmial.com')).toBe('ali@gmail.com');
        expect(suggestEmail('ali@hotmal.com')).toBe('ali@hotmail.com');
        expect(suggestEmail('ali@yaho.com')).toBe('ali@yahoo.com');
        expect(suggestEmail('ali@gmail.con')).toBe('ali@gmail.com');
    });

    it('keeps the part before the @ as typed', () => {
        expect(suggestEmail(' Ali.Tan@GMAIL.CMO ')).toBe('Ali.Tan@gmail.com');
    });

    it('stays quiet for a correct common domain', () => {
        expect(suggestEmail('ali@gmail.com')).toBeNull();
        expect(suggestEmail('ali@yahoo.com.my')).toBeNull();
    });

    it('stays quiet while the domain is still being typed', () => {
        expect(suggestEmail('ali@gm')).toBeNull();
        expect(suggestEmail('ali@gmail.c')).toBeNull();
    });

    it('stays quiet for a company domain far from any common one', () => {
        expect(suggestEmail('ali@sandbayresort.com')).toBeNull();
        expect(suggestEmail('ali@company.my')).toBeNull();
    });

    it('stays quiet without an @ or a name', () => {
        expect(suggestEmail('ali')).toBeNull();
        expect(suggestEmail('@gmial.com')).toBeNull();
    });
});
