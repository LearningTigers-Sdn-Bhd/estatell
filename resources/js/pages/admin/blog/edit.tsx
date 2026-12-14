import { Head, router, useForm } from '@inertiajs/react';
import {
    EyeOff,
    FileText,
    MoreHorizontal,
    Save,
    Search,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { BlogCoverCard } from '@/components/pms/blog/blog-cover-card';
import { DeleteBlogPostDialog } from '@/components/pms/blog/delete-blog-post-dialog';
import { MarkdownEditor } from '@/components/pms/blog/markdown-editor';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { SaveBar } from '@/components/pms/save-bar';
import { StatusBadge } from '@/components/pms/status-badge';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { Workspace } from '@/components/pms/workspace';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
    InputGroupTextarea,
} from '@/components/ui/input-group';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { dashboard } from '@/routes/admin';
import { edit, index, publish, unpublish, update } from '@/routes/admin/blog';
import { store as storeImage } from '@/routes/admin/blog/images';

type Post = App.Data.Platform.AdminBlogPostData;

const FORM_ID = 'blog-post-form';

function savedValues(post: Post) {
    return {
        title: post.title,
        slug: post.slug,
        excerpt: post.excerpt,
        body_markdown: post.bodyMarkdown,
        seo_title: post.seoTitle ?? '',
        seo_description: post.seoDescription ?? '',
    };
}

/**
 * The form for one post. The text and title sit in the main panel; the cover, URL and search fields in the rail. Save
 * sits in the floating Save bar while anything has changed. The page remounts it (by key) after each save, so it always
 * starts from the server copy.
 */
function BlogPostEditor({
    post,
    imageMaxKb,
}: {
    post: Post;
    imageMaxKb: number;
}) {
    const saved = savedValues(post);
    const form = useForm(saved);
    const { data, errors } = form;
    const dirty = (Object.keys(saved) as (keyof typeof saved)[]).some(
        (key) => data[key] !== saved[key],
    );
    const guard = useUnsavedChanges(dirty);
    const [editorKey, setEditorKey] = useState(0);
    const [deleting, setDeleting] = useState(false);
    const [changingStatus, setChangingStatus] = useState(false);

    const save = (onSuccess?: () => void) =>
        form.put(update.url(post.id), { preserveScroll: true, onSuccess });

    const changeStatus = () =>
        router.post(
            (post.published ? unpublish : publish).url(post.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setChangingStatus(true),
                onFinish: () => setChangingStatus(false),
            },
        );

    return (
        <>
            <Head title={post.title} />
            <div className="flex min-h-0 flex-1 flex-col gap-6 overflow-y-auto p-4 lg:overflow-hidden">
                <PageHeader
                    title={post.title}
                    description={
                        post.publishedAt
                            ? `First published ${post.publishedAt}. By the Estatell Team.`
                            : 'Not published yet. By the Estatell Team.'
                    }
                    back={{ href: index.url(), label: 'Blog' }}
                    badge={<StatusBadge status={post.status} />}
                    actions={
                        <>
                            <Button
                                variant={post.published ? 'outline' : 'default'}
                                disabled={changingStatus || dirty}
                                focusableWhenDisabled
                                title={
                                    dirty
                                        ? 'Save your changes first.'
                                        : undefined
                                }
                                onClick={changeStatus}
                            >
                                {changingStatus ? (
                                    <Spinner data-icon="inline-start" />
                                ) : post.published ? (
                                    <EyeOff data-icon="inline-start" />
                                ) : (
                                    <Send data-icon="inline-start" />
                                )}
                                {post.published ? 'Move to draft' : 'Publish'}
                            </Button>
                            <DropdownMenu>
                                <DropdownMenuTrigger
                                    render={
                                        <Button
                                            variant="outline"
                                            size="icon"
                                            aria-label="More actions"
                                        />
                                    }
                                >
                                    <MoreHorizontal />
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem
                                        variant="destructive"
                                        onClick={() => setDeleting(true)}
                                    >
                                        <Trash2 />
                                        Delete post
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </>
                    }
                />

                <Workspace
                    asideLabel="Post settings"
                    asideWidth="wide"
                    aside={
                        <div className="flex flex-col gap-6">
                            <BlogCoverCard
                                postId={post.id}
                                coverUrl={post.coverUrl}
                                coverOriginalUrl={post.coverOriginalUrl}
                            />
                            <section className="flex flex-col gap-4">
                                <PanelHeading
                                    icon={Search}
                                    title="Address and search"
                                    description="How the post shows in the address bar and in search results."
                                />
                                <div className="flex flex-col gap-5 px-2 pb-2">
                                    <Field data-invalid={!!errors.slug}>
                                        <FieldLabel htmlFor="slug">
                                            URL
                                        </FieldLabel>
                                        <InputGroup>
                                            <InputGroupAddon>
                                                <InputGroupText>
                                                    /blog/
                                                </InputGroupText>
                                            </InputGroupAddon>
                                            <InputGroupInput
                                                id="slug"
                                                value={data.slug}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'slug',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={160}
                                                disabled={post.slugLocked}
                                                aria-invalid={!!errors.slug}
                                            />
                                        </InputGroup>
                                        <FieldDescription>
                                            {post.slugLocked
                                                ? 'Fixed once published, so links keep working.'
                                                : 'Lower-case letters, numbers and dashes.'}
                                        </FieldDescription>
                                        <FieldError>{errors.slug}</FieldError>
                                    </Field>
                                    <Field data-invalid={!!errors.seo_title}>
                                        <FieldLabel htmlFor="seo-title">
                                            Search title
                                            <OptionalBadge />
                                        </FieldLabel>
                                        <InputGroup>
                                            <InputGroupInput
                                                id="seo-title"
                                                value={data.seo_title}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'seo_title',
                                                        event.target.value,
                                                    )
                                                }
                                                maxLength={70}
                                                placeholder={data.title}
                                                aria-invalid={
                                                    !!errors.seo_title
                                                }
                                            />
                                            <InputGroupAddon align="inline-end">
                                                <InputGroupText className="tabular-nums">
                                                    {data.seo_title.length}/70
                                                </InputGroupText>
                                            </InputGroupAddon>
                                        </InputGroup>
                                        <FieldDescription>
                                            Empty uses the title.
                                        </FieldDescription>
                                        <FieldError>
                                            {errors.seo_title}
                                        </FieldError>
                                    </Field>
                                    <Field
                                        data-invalid={!!errors.seo_description}
                                    >
                                        <FieldLabel htmlFor="seo-description">
                                            Search description
                                            <OptionalBadge />
                                        </FieldLabel>
                                        <InputGroup>
                                            <InputGroupTextarea
                                                id="seo-description"
                                                value={data.seo_description}
                                                onChange={(event) =>
                                                    form.setData(
                                                        'seo_description',
                                                        event.target.value,
                                                    )
                                                }
                                                rows={3}
                                                maxLength={160}
                                                placeholder={data.excerpt}
                                                aria-invalid={
                                                    !!errors.seo_description
                                                }
                                            />
                                            <InputGroupAddon
                                                align="block-end"
                                                className="border-t"
                                            >
                                                <InputGroupText>
                                                    Empty uses the excerpt.
                                                </InputGroupText>
                                                <InputGroupText className="ml-auto tabular-nums">
                                                    {
                                                        data.seo_description
                                                            .length
                                                    }
                                                    /160
                                                </InputGroupText>
                                            </InputGroupAddon>
                                        </InputGroup>
                                        <FieldError>
                                            {errors.seo_description}
                                        </FieldError>
                                    </Field>
                                </div>
                            </section>
                        </div>
                    }
                >
                    <form
                        id={FORM_ID}
                        className="flex flex-col gap-5"
                        onSubmit={(event) => {
                            event.preventDefault();
                            save();
                        }}
                    >
                        <PanelHeading
                            icon={FileText}
                            title="Post"
                            description="Write in Rich text or Markdown. Both edit the same text."
                        />
                        <div className="flex flex-col gap-5 px-2 pb-2">
                            <Field data-invalid={!!errors.title}>
                                <FieldLabel htmlFor="title">Title</FieldLabel>
                                <Input
                                    id="title"
                                    value={data.title}
                                    onChange={(event) =>
                                        form.setData(
                                            'title',
                                            event.target.value,
                                        )
                                    }
                                    maxLength={150}
                                    aria-invalid={!!errors.title}
                                />
                                <FieldError>{errors.title}</FieldError>
                            </Field>
                            <Field data-invalid={!!errors.excerpt}>
                                <FieldLabel htmlFor="excerpt">
                                    Excerpt
                                </FieldLabel>
                                <Textarea
                                    id="excerpt"
                                    value={data.excerpt}
                                    onChange={(event) =>
                                        form.setData(
                                            'excerpt',
                                            event.target.value,
                                        )
                                    }
                                    rows={2}
                                    maxLength={300}
                                    aria-invalid={!!errors.excerpt}
                                />
                                <FieldDescription>
                                    Shown on the blog list and under the title.
                                </FieldDescription>
                                <FieldError>{errors.excerpt}</FieldError>
                            </Field>
                            <Field data-invalid={!!errors.body_markdown}>
                                <MarkdownEditor
                                    key={editorKey}
                                    id="body"
                                    label={
                                        <FieldLabel htmlFor="body">
                                            Content
                                        </FieldLabel>
                                    }
                                    value={data.body_markdown}
                                    onChange={(markdown) =>
                                        form.setData('body_markdown', markdown)
                                    }
                                    uploadUrl={storeImage.url(post.id)}
                                    imageMaxKb={imageMaxKb}
                                    invalid={!!errors.body_markdown}
                                />
                                <FieldError>{errors.body_markdown}</FieldError>
                            </Field>
                        </div>
                    </form>
                </Workspace>
            </div>

            {dirty && (
                <SaveBar
                    name={post.title}
                    processing={form.processing}
                    onDiscard={() => {
                        form.setData(saved);
                        form.clearErrors();
                        setEditorKey((key) => key + 1);
                    }}
                    saveButton={
                        <Button
                            type="submit"
                            form={FORM_ID}
                            disabled={form.processing}
                            focusableWhenDisabled
                        >
                            {form.processing ? (
                                <Spinner data-icon="inline-start" />
                            ) : (
                                <Save data-icon="inline-start" />
                            )}
                            Save post
                        </Button>
                    }
                />
            )}

            <UnsavedChangesDialog
                guard={guard}
                name={post.title}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
            <DeleteBlogPostDialog
                post={
                    deleting
                        ? {
                              id: post.id,
                              title: post.title,
                              published: post.published,
                          }
                        : null
                }
                onOpenChange={setDeleting}
            />
        </>
    );
}

/** Admin › Blog › {post}. */
export default function BlogPostEdit({
    post,
    imageMaxKb,
}: {
    post: Post;
    imageMaxKb: number;
}) {
    return (
        <BlogPostEditor
            key={`${post.id}-${post.updatedAt}`}
            post={post}
            imageMaxKb={imageMaxKb}
        />
    );
}

BlogPostEdit.layout = (props: { post: Post }) => ({
    variant: 'fixed' as const,
    breadcrumbs: [
        { title: 'Admin', href: dashboard() },
        { title: 'Blog', href: index() },
        { title: props.post.title, href: edit(props.post.id) },
    ],
});
