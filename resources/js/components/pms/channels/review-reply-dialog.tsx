import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Field, FieldError } from '@/components/ui/field';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { reply } from '@/routes/channel-manager/reviews';

type Review = App.Data.Channels.Reviews.ChannelReviewData;

/** The hotel's public reply to one OTA review. The OTAs take one reply, so it cannot be changed after. */
export function ReviewReplyDialog({ review }: { review: Review }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ body: '' });

    const send = (event: FormEvent) => {
        event.preventDefault();
        form.post(reply.url({ review: review.id }), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setOpen(false);
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger render={<Button variant="outline" size="sm" />}>
                Reply
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={send} className="flex flex-col gap-4">
                    <DialogHeader>
                        <DialogTitle>Reply on {review.channel}</DialogTitle>
                        <DialogDescription>
                            Your reply is public on {review.channel}. It can be
                            sent once and not changed after.
                        </DialogDescription>
                    </DialogHeader>
                    <Field data-invalid={!!form.errors.body}>
                        <Textarea
                            value={form.data.body}
                            onChange={(event) =>
                                form.setData('body', event.target.value)
                            }
                            aria-label="Reply"
                            rows={6}
                            maxLength={5000}
                        />
                        <FieldError>{form.errors.body}</FieldError>
                    </Field>
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={
                                form.processing || form.data.body.trim() === ''
                            }
                        >
                            {form.processing && (
                                <Spinner data-icon="inline-start" />
                            )}
                            Send reply
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
