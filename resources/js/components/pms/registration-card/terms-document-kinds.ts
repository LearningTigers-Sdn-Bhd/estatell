import { edit as settingsEdit } from '@/routes/settings';
import { layout, letters } from '@/routes/settings/confirmation-letter';
import {
    destroy as destroyLetter,
    edit as editLetter,
    store as storeLetter,
} from '@/routes/settings/confirmation-letter/letters/documents';
import { apply as applyLetterPreset } from '@/routes/settings/confirmation-letter/letters/preset';
import { store as storeLetterVersion } from '@/routes/settings/confirmation-letter/letters/versions';
import { general, terms } from '@/routes/settings/registration-card';
import {
    destroy as destroyTerms,
    edit as editTerms,
    store as storeTerms,
} from '@/routes/settings/registration-card/terms/documents';
import { apply as applyTermsPreset } from '@/routes/settings/registration-card/terms/preset';
import { store as storeTermsVersion } from '@/routes/settings/registration-card/terms/versions';
import type { BreadcrumbItem } from '@/types';

type Kind = App.Enums.TermsDocumentKind;

/** The routes and the words of one kind of terms document. The list, the editor and its page share them. */
export type TermsDocumentKindConfig = {
    list: typeof terms;
    edit: typeof editTerms;
    store: typeof storeTerms;
    destroy: typeof destroyTerms;
    storeVersion: typeof storeTermsVersion;
    applyPreset: typeof applyTermsPreset;
    /** The crumbs above the list, ending with the list itself. */
    crumbs: () => BreadcrumbItem[];
    words: {
        listTitle: string;
        listDescription: string;
        newButton: string;
        dialogTitle: string;
        createButton: string;
        emptyTitle: string;
        emptyDescription: string;
        textTitle: string;
        textName: string;
        previewDescription: string;
        deleteButton: string;
        usedByDefault: string;
    };
};

export const termsDocumentKinds: Record<Kind, TermsDocumentKindConfig> = {
    registration_terms: {
        list: terms,
        edit: editTerms,
        store: storeTerms,
        destroy: destroyTerms,
        storeVersion: storeTermsVersion,
        applyPreset: applyTermsPreset,
        crumbs: () => [
            { title: 'Settings', href: settingsEdit() },
            { title: 'Registration card', href: general() },
            { title: 'Terms', href: terms() },
        ],
        words: {
            listTitle: 'Terms',
            listDescription:
                'What guests agree to when signing. Each change is a new version, so signed cards keep the text they signed.',
            newButton: 'New document',
            dialogTitle: 'New terms document',
            createButton: 'Create document',
            emptyTitle: 'No terms documents yet',
            emptyDescription:
                'Add one so guests have terms to agree to when signing.',
            textTitle: 'Terms text',
            textName: 'the terms text',
            previewDescription:
                'What the guest reads before signing, with sample details.',
            deleteButton: 'Delete document',
            usedByDefault:
                'Room types with no document of their own use it too.',
        },
    },
    confirmation_letter: {
        list: letters,
        edit: editLetter,
        store: storeLetter,
        destroy: destroyLetter,
        storeVersion: storeLetterVersion,
        applyPreset: applyLetterPreset,
        crumbs: () => [
            { title: 'Settings', href: settingsEdit() },
            { title: 'Confirmation letter', href: layout() },
            { title: 'Letters', href: letters() },
        ],
        words: {
            listTitle: 'Letters',
            listDescription:
                'The text of the confirmation letter. Each change is a new version. A room type can have its own letter.',
            newButton: 'New letter',
            dialogTitle: 'New letter',
            createButton: 'Create letter',
            emptyTitle: 'No letters yet',
            emptyDescription:
                'Add one so you can print a confirmation letter for a booking.',
            textTitle: 'Letter text',
            textName: 'the letter text',
            previewDescription:
                'What the guest reads, with sample booking details.',
            deleteButton: 'Delete letter',
            usedByDefault: 'Room types with no letter of their own use it too.',
        },
    },
};
