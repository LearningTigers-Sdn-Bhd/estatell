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
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { importMethod } from '@/routes/admin/blog';

type Props = {
    post: { id: number; title: string; published: boolean };
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

/**
 * Replace the post's Details fields and text from a `.md` file. The server reads and saves it; a key missing from the
 * front matter keeps its value.
 */
export function ImportBlogPostDialog({ post, open, onOpenChange }: Props) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        Import into {post.title}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        The file replaces the title, excerpt, search fields and
                        text of this post. A field the file leaves out keeps its
                        value.
                        {post.published && ' The changes go live at once.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <Form
                    {...importMethod.form(post.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => onOpenChange(false)}
                    disableWhileProcessing
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <Field
                                data-invalid={errors.file ? true : undefined}
                            >
                                <FieldLabel htmlFor="blog-import-file">
                                    Markdown file
                                </FieldLabel>
                                <Input
                                    id="blog-import-file"
                                    type="file"
                                    name="file"
                                    accept=".md,text/markdown"
                                    required
                                    aria-invalid={
                                        errors.file ? true : undefined
                                    }
                                />
                                <FieldError>{errors.file}</FieldError>
                            </Field>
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
                                    Import
                                </Button>
                            </AlertDialogFooter>
                        </>
                    )}
                </Form>
            </AlertDialogContent>
        </AlertDialog>
    );
}
