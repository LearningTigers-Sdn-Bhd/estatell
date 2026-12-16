import { Form } from '@inertiajs/react';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { destroy } from '@/routes/admin/ai-templates';

type Props = {
    template: App.Data.AiAssistant.AiTemplateData | null;
    onOpenChange: (open: boolean) => void;
};

/** Confirms deleting an AI template, or says why it cannot be deleted. */
export function DeleteAiTemplateDialog({ template, onOpenChange }: Props) {
    return (
        <AlertDialog open={template !== null} onOpenChange={onOpenChange}>
            {template &&
                (template.deleteBlockedReason ? (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                {template.name} cannot be deleted
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {template.deleteBlockedReason}
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Close</AlertDialogCancel>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                ) : (
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Delete {template.name}?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                The template, its draft and every published
                                version are deleted for good. No property uses
                                it. This cannot be undone.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <Form
                            {...destroy.form(template.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => onOpenChange(false)}
                            disableWhileProcessing
                        >
                            {({ processing }) => (
                                <AlertDialogFooter>
                                    <AlertDialogCancel disabled={processing}>
                                        Cancel
                                    </AlertDialogCancel>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        focusableWhenDisabled
                                    >
                                        {processing && (
                                            <Spinner data-icon="inline-start" />
                                        )}
                                        Delete template
                                    </Button>
                                </AlertDialogFooter>
                            )}
                        </Form>
                    </AlertDialogContent>
                ))}
        </AlertDialog>
    );
}
