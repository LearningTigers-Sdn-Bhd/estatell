import {
    TermsDocumentPage,
    termsDocumentPageLayout,
} from '@/components/pms/registration-card/terms-document-page';

/** Settings › Registration card › Terms › {document}. */
export default function TermsDocumentEdit(props: {
    document: App.Data.Registration.TermsDocumentData;
    editor: App.Data.Registration.TermsEditorData;
}) {
    return <TermsDocumentPage {...props} />;
}

TermsDocumentEdit.layout = termsDocumentPageLayout;
