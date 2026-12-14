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
import { destroy } from '@/routes/admin/blog';

type Props = {
    post: { id: number; title: string; published: boolean } | null;
    onOpenChange: (open: boolean) => void;
};

export function DeleteBlogPostDialog({ post, onOpenChange }: Props) {
    return (
        <AlertDialog open={post !== null} onOpenChange={onOpenChange}>
            {post && (
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete {post.title}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            The post and its images are deleted for good.
                            {post.published &&
                                ' It leaves the public blog, and links to it stop working.'}{' '}
                            This cannot be undone.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <Form
                        {...destroy.form(post.id)}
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
                                    Delete post
                                </Button>
                            </AlertDialogFooter>
                        )}
                    </Form>
                </AlertDialogContent>
            )}
        </AlertDialog>
    );
}
