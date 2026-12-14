import { useForm } from '@inertiajs/react';
import { FormOverlay } from '@/components/pms/form-overlay';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { useFreshOnOpen } from '@/components/pms/use-fresh-on-open';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';
import { Textarea } from '@/components/ui/textarea';
import { store, update } from '@/routes/admin/blog/categories';

type Category = App.Data.Platform.AdminBlogCategoryData;

type Props = {
    /** The category to edit. Leave out to add one. */
    category?: Category;
    open: boolean;
    onOpenChange: (open: boolean) => void;
};

function BlogCategoryForm({ category, open, onOpenChange }: Props) {
    const form = useForm({
        name: category?.name ?? '',
        slug: category?.slug ?? '',
        description: category?.description ?? '',
    });
    const { data, errors } = form;
    const options = {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => onOpenChange(false),
    };

    return (
        <FormOverlay
            variant="dialog"
            open={open}
            onOpenChange={onOpenChange}
            title={category ? `Edit ${category.name}` : 'New category'}
            description="Each category has its own page on the blog."
            errors={errors}
            dirty={form.isDirty}
            onSubmit={() =>
                category
                    ? form.put(update.url(category.id), options)
                    : form.post(store.url(), options)
            }
            submitLabel={category ? 'Save category' : 'Add category'}
            processing={form.processing}
        >
            <Field data-invalid={!!errors.name}>
                <FieldLabel htmlFor="blog-category-name">Name</FieldLabel>
                <Input
                    id="blog-category-name"
                    placeholder="e.g. Pricing"
                    maxLength={60}
                    autoComplete="off"
                    autoFocus
                    value={data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    aria-invalid={!!errors.name}
                />
                <FieldError>{errors.name}</FieldError>
            </Field>
            <Field data-invalid={!!errors.slug}>
                <FieldLabel htmlFor="blog-category-slug">URL</FieldLabel>
                <InputGroup>
                    <InputGroupAddon>
                        <InputGroupText>/blog/category/</InputGroupText>
                    </InputGroupAddon>
                    <InputGroupInput
                        id="blog-category-slug"
                        placeholder="Made from the name"
                        maxLength={80}
                        disabled={category?.slugLocked}
                        value={data.slug}
                        onChange={(event) =>
                            form.setData('slug', event.target.value)
                        }
                        aria-invalid={!!errors.slug}
                    />
                </InputGroup>
                <FieldDescription>
                    {category?.slugLocked
                        ? 'Fixed while a published post uses it, so links keep working.'
                        : 'Lower-case letters, numbers and dashes.'}
                </FieldDescription>
                <FieldError>{errors.slug}</FieldError>
            </Field>
            <Field data-invalid={!!errors.description}>
                <FieldLabel htmlFor="blog-category-description">
                    Description
                    <OptionalBadge />
                </FieldLabel>
                <Textarea
                    id="blog-category-description"
                    rows={2}
                    maxLength={160}
                    value={data.description}
                    onChange={(event) =>
                        form.setData('description', event.target.value)
                    }
                    aria-invalid={!!errors.description}
                />
                <FieldDescription>
                    Shown under the heading on the category page and in search
                    results.
                </FieldDescription>
                <FieldError>{errors.description}</FieldError>
            </Field>
        </FormOverlay>
    );
}

/** Adds a blog category, or edits the given one. */
export function BlogCategoryDialog(props: Props) {
    return (
        <BlogCategoryForm key={String(useFreshOnOpen(props.open))} {...props} />
    );
}
