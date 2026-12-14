import { useForm } from '@inertiajs/react';
import { CalendarClock, Send } from 'lucide-react';
import { useState } from 'react';
import { formatDate } from '@/components/pms/date-text';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { publish } from '@/routes/admin/blog';

export type PublishablePost = {
    id: number;
    title: string;
    /** A post that was live keeps its first date, so it cannot be scheduled. */
    wasLive: boolean;
    /** `Y-m-d H:i` in Malaysia time while the post is scheduled. */
    scheduledFor: string | null;
};

type Props = {
    post: PublishablePost | null;
    onOpenChange: (open: boolean) => void;
};

/** Tomorrow at 9:00, as a `datetime-local` value. The server reads it as Malaysia time. */
function tomorrowMorning(): string {
    const date = new Date();
    date.setDate(date.getDate() + 1);
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T09:00`;
}

function PublishBlogPostForm({
    post,
    open,
    onOpenChange,
}: {
    post: PublishablePost;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const form = useForm({
        mode: 'now',
        publish_at: post.scheduledFor?.replace(' ', 'T') ?? tomorrowMorning(),
    });
    const { data, errors } = form;
    const scheduling = data.mode === 'schedule';

    const submit = () => {
        form.transform((values) => ({
            publish_at: values.mode === 'schedule' ? values.publish_at : null,
        }));
        form.post(publish.url(post.id), {
            preserveScroll: true,
            onSuccess: () => onOpenChange(false),
        });
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={`Publish ${post.title}?`}
            description={
                post.scheduledFor
                    ? `Scheduled for ${formatDate(post.scheduledFor)}, Malaysia time.`
                    : undefined
            }
            errors={errors}
            onSubmit={submit}
            submitLabel={scheduling ? 'Schedule' : 'Publish'}
            processing={form.processing}
        >
            <ChoiceCards
                id="blog-publish-mode"
                legend="When"
                columns={1}
                value={data.mode}
                onValueChange={(mode) => form.setData('mode', mode)}
                choices={[
                    {
                        value: 'now',
                        label: 'Publish now',
                        description: 'The post goes on the blog at once.',
                        icon: Send,
                    },
                    {
                        value: 'schedule',
                        label: 'Schedule',
                        description: post.wasLive
                            ? 'This post was live before, so it keeps its first date.'
                            : 'The post goes on the blog at this time.',
                        icon: CalendarClock,
                        disabled: post.wasLive,
                    },
                ]}
            />
            {scheduling && (
                <Field data-invalid={!!errors.publish_at}>
                    <FieldLabel htmlFor="blog-publish-at">
                        Date and time (Malaysia time)
                    </FieldLabel>
                    <Input
                        id="blog-publish-at"
                        name="publish_at"
                        type="datetime-local"
                        value={data.publish_at}
                        onChange={(event) =>
                            form.setData('publish_at', event.target.value)
                        }
                        aria-invalid={!!errors.publish_at}
                    />
                    <FieldError>{errors.publish_at}</FieldError>
                </Field>
            )}
        </FormOverlay>
    );
}

/**
 * Publish now or schedule a blog post. The list's Published switch and the editor's Publish button both open it. A
 * scheduled post opens with Publish now picked and its time filled in, so the admin can publish early or move the time.
 */
export function PublishBlogPostDialog({ post, onOpenChange }: Props) {
    const open = post !== null;
    const key = useFreshOnOpen(open);
    const [shown, setShown] = useState(post);

    if (post !== null && post !== shown) {
        setShown(post);
    }

    if (shown === null) {
        return null;
    }

    return (
        <PublishBlogPostForm
            key={key}
            post={shown}
            open={open}
            onOpenChange={onOpenChange}
        />
    );
}
