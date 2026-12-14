import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { store } from '@/routes/admin/blog';

type Props = { open: boolean; onOpenChange: (open: boolean) => void };

function NewBlogPostForm({ open, onOpenChange }: Props) {
    const form = useForm({ title: '', excerpt: '' });
    const { data, errors } = form;

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title="New post"
            description="Saved as a draft. You write the post on the next page."
            errors={errors}
            dirty={form.isDirty}
            onSubmit={() => form.post(store.url())}
            submitLabel="Create draft"
            processing={form.processing}
        >
            <Field data-invalid={!!errors.title}>
                <FieldLabel htmlFor="blog-post-title">Title</FieldLabel>
                <Input
                    id="blog-post-title"
                    name="title"
                    placeholder="e.g. How to cut OTA commission"
                    maxLength={150}
                    value={data.title}
                    onChange={(event) =>
                        form.setData('title', event.target.value)
                    }
                    aria-invalid={!!errors.title}
                    autoFocus
                />
                <FieldError>{errors.title}</FieldError>
            </Field>
            <Field data-invalid={!!errors.excerpt}>
                <FieldLabel htmlFor="blog-post-excerpt">Excerpt</FieldLabel>
                <Textarea
                    id="blog-post-excerpt"
                    name="excerpt"
                    rows={3}
                    maxLength={300}
                    value={data.excerpt}
                    onChange={(event) =>
                        form.setData('excerpt', event.target.value)
                    }
                    aria-invalid={!!errors.excerpt}
                />
                <FieldDescription>
                    One or two sentences for the blog list and search results.
                </FieldDescription>
                <FieldError>{errors.excerpt}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Starts a draft from Admin › Blog. On success the server opens the editor. */
export function NewBlogPostDialog(props: Props) {
    return (
        <NewBlogPostForm key={String(useFreshOnOpen(props.open))} {...props} />
    );
}
