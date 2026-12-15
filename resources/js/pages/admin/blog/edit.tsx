import { Head, router, useForm, useHttp } from '@inertiajs/react';
import {
    CalendarX,
    Download,
    EyeOff,
    FileText,
    FileUp,
    MoreHorizontal,
    PenLine,
    Save,
    Search,
    Send,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { BlogCoverCard } from '@/components/pms/blog/blog-cover-card';
import { BlogPostPreview } from '@/components/pms/blog/blog-post-preview';
import type { BlogPostPreviewValues } from '@/components/pms/blog/blog-post-preview';
import { DeleteBlogPostDialog } from '@/components/pms/blog/delete-blog-post-dialog';
import { formatDate } from '@/components/pms/date-text';
import { ImportBlogPostDialog } from '@/components/pms/blog/import-blog-post-dialog';
import { PublishBlogPostDialog } from '@/components/pms/blog/publish-blog-post-dialog';
import { OptionalBadge } from '@/components/pms/optional-badge';
import { PageHeader } from '@/components/pms/page-header';
import { PanelHeading } from '@/components/pms/panel-heading';
import { SaveBar } from '@/components/pms/save-bar';
import { StatusBadge } from '@/components/pms/status-badge';
import { SummaryToggle } from '@/components/pms/summary-toggle';
import { TabLinks, withTabCrumb } from '@/components/pms/tab-links';
import { TagInput } from '@/components/pms/guests/tag-input';
import { TransportPicker } from '@/components/pms/transport-picker';
import type { TabLink } from '@/components/pms/tab-links';
import { UnsavedChangesDialog } from '@/components/pms/unsaved-changes-dialog';
import { useSummaryHidden } from '@/components/pms/use-summary-hidden';
import { Workspace } from '@/components/pms/workspace';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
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
import type { TransportPick, TransportPickOption } from '@/lib/transport-picks';
import { dashboard } from '@/routes/admin';
import {
    content,
    edit,
    exportMethod,
    index,
    preview,
    unpublish,
    update,
} from '@/routes/admin/blog';
import { update as updateContent } from '@/routes/admin/blog/content';
import { store as storeImage } from '@/routes/admin/blog/images';

/** Tiptap is large, so only the Content tab loads it. */
const MarkdownEditor = lazy(() =>
    import('@/components/pms/blog/markdown-editor').then((module) => ({
        default: module.MarkdownEditor,
    })),
);

/** A category the Category picker lists. */
type BlogCategoryOption = App.Data.Platform.BlogCategoryOptionData;

type Post = App.Data.Platform.AdminBlogPostData;

/** Match BlogPost::KEYWORDS_MAX and KEYWORD_MAX_LENGTH. */
const KEYWORDS_MAX = 10;
const KEYWORD_MAX_LENGTH = 60;

type Tab = 'details' | 'content';

/** Whether the Preview rail is hidden. The page holds it, so a tab switch keeps it without a flash. */
type PreviewRail = { hidden: boolean; toggle: () => void };

const FORM_ID = 'blog-post-form';

/** How long typing must pause before the preview asks the server for the text's HTML. */
const PREVIEW_DELAY_MS = 400;

/** The editor tabs, for the tab bar and the breadcrumbs. */
function blogPostTabs(postId: number): TabLink[] {
    return [
        {
            value: 'details',
            label: 'Details',
            icon: SlidersHorizontal,
            href: edit(postId),
        },
        {
            value: 'content',
            label: 'Content',
            icon: PenLine,
            href: content(postId),
        },
    ];
}

/** The saved post, as the preview shows it. */
function savedPreview(post: Post): BlogPostPreviewValues {
    return {
        title: post.title,
        excerpt: post.excerpt,
        slug: post.slug,
        seoTitle: post.seoTitle ?? '',
        seoDescription: post.seoDescription ?? '',
        bodyHtml: post.bodyHtml,
    };
}

/**
 * What both tabs share: the header with Publish and Delete, the tab bar, and the Workspace with the Preview rail. Publish
 * and Move to draft are off while the open tab has unsaved changes. The toggle after the tabs hides the preview; one
 * choice, kept in the browser, serves both tabs.
 */
function BlogPostShell({
    post,
    tab,
    blogUrl,
    dirty,
    previewValues,
    previewLoading = false,
    preview,
    children,
}: {
    post: Post;
    tab: Tab;
    blogUrl: string;
    preview: PreviewRail;
    dirty: boolean;
    previewValues: BlogPostPreviewValues;
    previewLoading?: boolean;
    children: ReactNode;
}) {
    const [deleting, setDeleting] = useState(false);
    const [importing, setImporting] = useState(false);
    const [changingStatus, setChangingStatus] = useState(false);
    const [publishing, setPublishing] = useState(false);

    /** Moves a live post back to draft, or cancels a schedule. */
    const moveToDraft = () =>
        router.post(
            unpublish.url(post.id),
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
                            ? `First published ${formatDate(post.publishedAt)}. By the Estatell Team.`
                            : post.scheduledFor
                              ? `Scheduled for ${formatDate(post.scheduledFor)}, Malaysia time. By the Estatell Team.`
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
                                onClick={() =>
                                    post.published
                                        ? moveToDraft()
                                        : setPublishing(true)
                                }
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
                                <DropdownMenuContent
                                    align="end"
                                    className="w-auto min-w-48"
                                >
                                    <DropdownMenuItem
                                        disabled={dirty}
                                        onClick={() => setImporting(true)}
                                    >
                                        <FileUp />
                                        Import .md file
                                    </DropdownMenuItem>
                                    <DropdownMenuItem
                                        disabled={dirty}
                                        render={
                                            <a
                                                href={exportMethod.url(post.id)}
                                                download
                                            />
                                        }
                                    >
                                        <Download />
                                        Export .md file
                                    </DropdownMenuItem>
                                    {post.scheduledFor && (
                                        <DropdownMenuItem
                                            disabled={changingStatus}
                                            onClick={moveToDraft}
                                        >
                                            <CalendarX />
                                            Cancel schedule
                                        </DropdownMenuItem>
                                    )}
                                    <DropdownMenuSeparator />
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

                <TabLinks
                    activeTab={tab}
                    tabs={blogPostTabs(post.id)}
                    panelWidth="full"
                    className="flex flex-col gap-4 lg:min-h-0 lg:flex-1"
                    panelClassName="flex flex-col lg:min-h-0 lg:flex-1"
                    trailing={
                        <div className="ml-auto">
                            <SummaryToggle
                                name="preview"
                                hidden={preview.hidden}
                                onToggle={preview.toggle}
                            />
                        </div>
                    }
                >
                    <Workspace
                        asideLabel="Preview"
                        asideWidth="wide"
                        hideAside={preview.hidden}
                        aside={
                            <BlogPostPreview
                                values={previewValues}
                                coverUrl={post.coverUrl}
                                publishedAt={
                                    post.publishedAt ?? post.scheduledFor
                                }
                                blogUrl={blogUrl}
                                loading={previewLoading}
                            />
                        }
                    >
                        {children}
                    </Workspace>
                </TabLinks>
            </div>

            <PublishBlogPostDialog
                post={
                    publishing
                        ? {
                              id: post.id,
                              title: post.title,
                              wasLive: post.wasLive,
                              scheduledFor: post.scheduledFor,
                          }
                        : null
                }
                onOpenChange={setPublishing}
            />

            <ImportBlogPostDialog
                post={{
                    id: post.id,
                    title: post.title,
                    published: post.published,
                }}
                open={importing}
                onOpenChange={setImporting}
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

/** The floating Save bar for either tab. */
function BlogPostSaveBar({
    name,
    processing,
    onDiscard,
}: {
    name: string;
    processing: boolean;
    onDiscard: () => void;
}) {
    return (
        <SaveBar
            name={name}
            processing={processing}
            onDiscard={onDiscard}
            saveButton={
                <Button
                    type="submit"
                    form={FORM_ID}
                    disabled={processing}
                    focusableWhenDisabled
                >
                    {processing ? (
                        <Spinner data-icon="inline-start" />
                    ) : (
                        <Save data-icon="inline-start" />
                    )}
                    Save post
                </Button>
            }
        />
    );
}

/**
 * The Details tab: cover, title, excerpt, URL and search fields. The cover saves on its own as soon as it is cropped;
 * the rest saves from the floating Save bar.
 */
function BlogPostDetails({
    post,
    blogUrl,
    categories,
    keywordSuggestions,
    preview,
}: {
    post: Post;
    blogUrl: string;
    categories: BlogCategoryOption[];
    keywordSuggestions: string[];
    preview: PreviewRail;
}) {
    const saved = {
        title: post.title,
        slug: post.slug,
        excerpt: post.excerpt,
        blog_category_id:
            post.blogCategoryId === null ? '' : String(post.blogCategoryId),
        category_name: '',
        category_description: '',
        seo_title: post.seoTitle ?? '',
        seo_description: post.seoDescription ?? '',
        keywords: post.keywords,
    };
    const form = useForm(saved);
    const { data, errors } = form;
    const categoryOptions: TransportPickOption[] = categories.map(
        (category) => ({ ...category, active: true }),
    );
    const pickedCategory = categories.find(
        (category) => String(category.id) === data.blog_category_id,
    );
    const categoryPick: TransportPick | null = pickedCategory
        ? { id: pickedCategory.id, name: pickedCategory.name }
        : data.category_name !== ''
          ? { id: null, name: data.category_name }
          : null;
    const dirty = (Object.keys(saved) as (keyof typeof saved)[]).some((key) =>
        key === 'keywords'
            ? data.keywords.join('\n') !== saved.keywords.join('\n')
            : data[key] !== saved[key],
    );
    const guard = useUnsavedChanges(dirty);
    // A problem with one keyword comes back as `keywords.{index}`.
    const keywordError =
        errors.keywords ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('keywords.'),
        )?.[1];

    const save = (onSuccess?: () => void) =>
        form.put(update.url(post.id), { preserveScroll: true, onSuccess });

    return (
        <>
            <BlogPostShell
                post={post}
                tab="details"
                blogUrl={blogUrl}
                preview={preview}
                dirty={dirty}
                previewValues={{
                    title: data.title,
                    excerpt: data.excerpt,
                    slug: data.slug,
                    seoTitle: data.seo_title,
                    seoDescription: data.seo_description,
                    bodyHtml: post.bodyHtml,
                }}
            >
                <div className="flex flex-col gap-6">
                    <BlogCoverCard
                        postId={post.id}
                        coverUrl={post.coverUrl}
                        coverOriginalUrl={post.coverOriginalUrl}
                    />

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
                            description="The title and the short text shown on the blog list."
                        />
                        <div className="flex flex-col gap-5 pb-2">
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
                            <Field
                                data-invalid={
                                    !!errors.blog_category_id ||
                                    !!errors.category_name
                                }
                            >
                                <FieldLabel htmlFor="blog-category">
                                    Category
                                    <OptionalBadge />
                                </FieldLabel>
                                <TransportPicker
                                    id="blog-category"
                                    name="category"
                                    placeholder="Pick or type a category"
                                    options={categoryOptions}
                                    value={categoryPick}
                                    onValueChange={(pick) =>
                                        form.setData((current) => ({
                                            ...current,
                                            blog_category_id:
                                                pick?.id == null
                                                    ? ''
                                                    : String(pick.id),
                                            category_name:
                                                pick !== null &&
                                                pick.id === null
                                                    ? pick.name
                                                    : '',
                                            category_description:
                                                pick !== null &&
                                                pick.id === null
                                                    ? current.category_description
                                                    : '',
                                        }))
                                    }
                                    invalid={
                                        !!errors.blog_category_id ||
                                        !!errors.category_name
                                    }
                                />
                                <FieldDescription>
                                    Groups the post on the blog. Type a new name
                                    to add a category when you save.
                                </FieldDescription>
                                <FieldError>
                                    {errors.blog_category_id ??
                                        errors.category_name}
                                </FieldError>
                            </Field>
                            {categoryPick?.id === null && (
                                <Field
                                    data-invalid={!!errors.category_description}
                                >
                                    <FieldLabel htmlFor="blog-category-description">
                                        Description of {categoryPick.name}
                                        <OptionalBadge />
                                    </FieldLabel>
                                    <Textarea
                                        id="blog-category-description"
                                        rows={2}
                                        maxLength={160}
                                        value={data.category_description}
                                        onChange={(event) =>
                                            form.setData(
                                                'category_description',
                                                event.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            !!errors.category_description
                                        }
                                    />
                                    <FieldDescription>
                                        For the new category. Shown under the
                                        heading on its page and in search
                                        results.
                                    </FieldDescription>
                                    <FieldError>
                                        {errors.category_description}
                                    </FieldError>
                                </Field>
                            )}
                        </div>
                    </form>

                    <section className="flex flex-col gap-4">
                        <PanelHeading
                            icon={Search}
                            title="Address and search"
                            description="How the post shows in the address bar and in search results."
                        />
                        <div className="flex flex-col gap-5 pb-2">
                            <Field data-invalid={!!errors.slug}>
                                <FieldLabel htmlFor="slug">URL</FieldLabel>
                                <InputGroup>
                                    <InputGroupAddon>
                                        <InputGroupText>/blog/</InputGroupText>
                                    </InputGroupAddon>
                                    <InputGroupInput
                                        id="slug"
                                        form={FORM_ID}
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
                                        form={FORM_ID}
                                        value={data.seo_title}
                                        onChange={(event) =>
                                            form.setData(
                                                'seo_title',
                                                event.target.value,
                                            )
                                        }
                                        maxLength={70}
                                        placeholder={data.title}
                                        aria-invalid={!!errors.seo_title}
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
                                <FieldError>{errors.seo_title}</FieldError>
                            </Field>
                            <Field data-invalid={!!errors.seo_description}>
                                <FieldLabel htmlFor="seo-description">
                                    Search description
                                    <OptionalBadge />
                                </FieldLabel>
                                <InputGroup>
                                    <InputGroupTextarea
                                        id="seo-description"
                                        form={FORM_ID}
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
                                        aria-invalid={!!errors.seo_description}
                                    />
                                    <InputGroupAddon
                                        align="block-end"
                                        className="border-t"
                                    >
                                        <InputGroupText>
                                            Empty uses the excerpt.
                                        </InputGroupText>
                                        <InputGroupText className="ml-auto tabular-nums">
                                            {data.seo_description.length}
                                            /160
                                        </InputGroupText>
                                    </InputGroupAddon>
                                </InputGroup>
                                <FieldError>
                                    {errors.seo_description}
                                </FieldError>
                            </Field>
                            <Field data-invalid={!!keywordError}>
                                <FieldLabel htmlFor="keywords">
                                    Keywords
                                    <OptionalBadge />
                                </FieldLabel>
                                <TagInput
                                    id="keywords"
                                    value={data.keywords}
                                    onChange={(value) =>
                                        form.setData('keywords', value)
                                    }
                                    suggestions={keywordSuggestions}
                                    invalid={!!keywordError}
                                    maxLength={KEYWORD_MAX_LENGTH}
                                    placeholder="Search or add keywords"
                                    emptyText="Type a keyword to add it."
                                />
                                <FieldDescription>
                                    Up to {KEYWORDS_MAX}. Shown to SEO tools;
                                    Google ignores them.
                                </FieldDescription>
                                <FieldError>{keywordError}</FieldError>
                            </Field>
                        </div>
                    </section>
                </div>
            </BlogPostShell>

            {dirty && (
                <BlogPostSaveBar
                    name={post.title}
                    processing={form.processing}
                    onDiscard={() => {
                        form.setData(saved);
                        form.clearErrors();
                    }}
                />
            )}
            <UnsavedChangesDialog
                guard={guard}
                name={post.title}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </>
    );
}

/**
 * The HTML of the text being typed, for the Preview rail. It asks the server once typing pauses, and only shows the
 * answer for the latest text, so a slow answer never replaces a newer one.
 */
function useBodyPreview(post: Post, markdown: string) {
    const http = useHttp<{ body_markdown: string }, { html: string }>({
        body_markdown: '',
    });
    const [shown, setShown] = useState({
        for: post.bodyMarkdown,
        html: post.bodyHtml,
    });
    // The text of the latest request. A slower answer for older text is dropped.
    const latest = useRef(post.bodyMarkdown);

    useEffect(() => {
        if (markdown === shown.for) {
            latest.current = markdown;

            return;
        }

        const timer = window.setTimeout(() => {
            latest.current = markdown;
            http.transform(() => ({ body_markdown: markdown }));
            http.post(preview.url(post.id))
                .then((response) => {
                    if (response && latest.current === markdown) {
                        setShown({ for: markdown, html: response.html });
                    }
                })
                .catch(() => undefined);
        }, PREVIEW_DELAY_MS);

        return () => window.clearTimeout(timer);
        // `http` is a new object each render; the request only depends on the text.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [markdown]);

    return { html: shown.html, stale: markdown !== shown.for };
}

/** The Content tab: the text, in Rich text or Markdown. Saves from the floating Save bar. */
function BlogPostContent({
    post,
    blogUrl,
    imageMaxKb,
    preview,
}: {
    post: Post;
    blogUrl: string;
    imageMaxKb: number;
    preview: PreviewRail;
}) {
    const form = useForm({ body_markdown: post.bodyMarkdown });
    const { data, errors } = form;
    const dirty = data.body_markdown !== post.bodyMarkdown;
    const guard = useUnsavedChanges(dirty);
    const [editorKey, setEditorKey] = useState(0);
    const body = useBodyPreview(post, data.body_markdown);

    const save = (onSuccess?: () => void) =>
        form.put(updateContent.url(post.id), {
            preserveScroll: true,
            onSuccess,
        });

    return (
        <>
            <BlogPostShell
                post={post}
                tab="content"
                blogUrl={blogUrl}
                preview={preview}
                dirty={dirty}
                previewValues={{ ...savedPreview(post), bodyHtml: body.html }}
                previewLoading={body.stale}
            >
                <form
                    id={FORM_ID}
                    className="flex flex-col gap-5 lg:h-full"
                    onSubmit={(event) => {
                        event.preventDefault();
                        save();
                    }}
                >
                    <PanelHeading
                        icon={PenLine}
                        title="Content"
                        description="Write in Rich text or Markdown. Both edit the same text."
                    />
                    <div className="flex flex-col gap-5 pb-2 lg:min-h-0 lg:flex-1">
                        <Field
                            data-invalid={!!errors.body_markdown}
                            className="lg:min-h-0 lg:flex-1"
                        >
                            <Suspense
                                fallback={
                                    <div className="flex h-[36rem] items-center justify-center rounded-lg border lg:h-auto lg:min-h-80 lg:flex-1">
                                        <Spinner />
                                    </div>
                                }
                            >
                                <MarkdownEditor
                                    key={editorKey}
                                    id="body"
                                    label={
                                        <FieldLabel htmlFor="body">
                                            Text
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
                            </Suspense>
                            <FieldError>{errors.body_markdown}</FieldError>
                        </Field>
                    </div>
                </form>
            </BlogPostShell>

            {dirty && (
                <BlogPostSaveBar
                    name={post.title}
                    processing={form.processing}
                    onDiscard={() => {
                        form.setData('body_markdown', post.bodyMarkdown);
                        form.clearErrors();
                        setEditorKey((key) => key + 1);
                    }}
                />
            )}
            <UnsavedChangesDialog
                guard={guard}
                name={post.title}
                saving={form.processing}
                onSave={() => save(guard.proceed)}
            />
        </>
    );
}

/**
 * Admin › Blog › {post}. Two tabs, each its own URL that saves only its own fields: Details and Content. Both show the
 * Preview rail. The tab remounts (by key) after each save, so its form always starts from the server copy.
 */
export default function BlogPostEdit({
    tab,
    post,
    blogUrl,
    imageMaxKb,
    categories,
    keywordSuggestions,
}: {
    tab: Tab;
    post: Post;
    blogUrl: string;
    imageMaxKb: number;
    categories: BlogCategoryOption[];
    keywordSuggestions: string[];
}) {
    const key = `${post.id}-${post.updatedAt}`;
    const [previewHidden, togglePreview] = useSummaryHidden(
        'blog.preview-hidden',
    );
    const preview = { hidden: previewHidden, toggle: togglePreview };

    return tab === 'content' ? (
        <BlogPostContent
            key={key}
            post={post}
            blogUrl={blogUrl}
            imageMaxKb={imageMaxKb}
            preview={preview}
        />
    ) : (
        <BlogPostDetails
            key={key}
            post={post}
            blogUrl={blogUrl}
            categories={categories}
            keywordSuggestions={keywordSuggestions}
            preview={preview}
        />
    );
}

BlogPostEdit.layout = (props: { tab: Tab; post: Post }) => ({
    variant: 'fixed' as const,
    breadcrumbs: withTabCrumb(
        [
            { title: 'Admin', href: dashboard() },
            { title: 'Blog', href: index() },
            { title: props.post.title, href: edit(props.post.id) },
        ],
        blogPostTabs(props.post.id),
        props.tab,
    ),
});
