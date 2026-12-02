import {
    TermsDocumentPage,
    termsDocumentPageLayout,
} from '@/components/pms/registration-card/terms-document-page';

/** Settings › Confirmation letter › Letters › {letter}. */
export default function LetterDocumentEdit(props: {
    document: App.Data.Registration.TermsDocumentData;
    editor: App.Data.Registration.TermsEditorData;
}) {
    return <TermsDocumentPage {...props} />;
}

LetterDocumentEdit.layout = termsDocumentPageLayout;
