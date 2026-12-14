import { useHttp } from '@inertiajs/react';
import Image from '@tiptap/extension-image';
import { Markdown } from '@tiptap/markdown';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import type { Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Code,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListOrdered,
    Minus,
    Quote,
    Redo2,
    SquareCode,
    Strikethrough,
    Undo2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import { Toggle } from '@/components/ui/toggle';

type Mode = 'rich' | 'markdown';

function ToolbarToggle({
    icon: Icon,
    label,
    pressed,
    onPress,
    disabled,
}: {
    icon: LucideIcon;
    label: string;
    pressed?: boolean;
    onPress: () => void;
    disabled?: boolean;
}) {
    return (
        <Toggle
            size="sm"
            aria-label={label}
            title={label}
            pressed={pressed ?? false}
            onPressedChange={onPress}
            disabled={disabled}
        >
            <Icon />
        </Toggle>
    );
}

/** The link button: a small popover that sets, changes or removes the link on the selected text. */
function LinkButton({ editor, active }: { editor: Editor; active: boolean }) {
    const [open, setOpen] = useState(false);
    const [href, setHref] = useState('');

    const apply = () => {
        const chain = editor.chain().focus().extendMarkRange('link');

        if (href.trim() === '') {
            chain.unsetLink().run();
        } else {
            chain.setLink({ href: href.trim() }).run();
        }

        setOpen(false);
    };

    return (
        <Popover
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (next) {
                    setHref(
                        (editor.getAttributes('link').href as
                            | string
                            | undefined) ?? '',
                    );
                }
            }}
        >
            <PopoverTrigger
                render={
                    <Toggle
                        size="sm"
                        aria-label="Link"
                        title="Link"
                        pressed={active}
                    />
                }
            >
                <Link2 />
            </PopoverTrigger>
            <PopoverContent align="start" className="w-80">
                <form
                    className="flex gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply();
                    }}
                >
                    <Input
                        type="url"
                        value={href}
                        onChange={(event) => setHref(event.target.value)}
                        placeholder="https://"
                        aria-label="Link address"
                        autoFocus
                    />
                    <Button type="submit">
                        {href.trim() === '' && active ? 'Remove' : 'Apply'}
                    </Button>
                </form>
            </PopoverContent>
        </Popover>
    );
}

/**
 * Upload an image for the post body and put it where the cursor is. The server stores it with the post and answers
 * with its URL, so the Markdown holds a normal image link.
 */
function ImageButton({
    editor,
    uploadUrl,
    maxKb,
}: {
    editor: Editor;
    uploadUrl: string;
    maxKb: number;
}) {
    const fileInput = useRef<HTMLInputElement>(null);
    const http = useHttp<{ image: File | null }, { url: string }>({
        image: null,
    });

    const upload = (file: File) => {
        if (file.size > maxKb * 1024) {
            toast.add({
                title: `The image must be ${maxKb / 1024} MB or smaller.`,
                type: 'error',
            });

            return;
        }

        http.transform(() => ({ image: file }));
        http.post(uploadUrl)
            .then(({ url }) =>
                editor
                    .chain()
                    .focus()
                    .setImage({
                        src: url,
                        alt: file.name.replace(/\.[^.]+$/, ''),
                    })
                    .run(),
            )
            .catch(() =>
                toast.add({
                    title:
                        http.errors.image ??
                        'Upload failed. Check your connection and try again.',
                    type: 'error',
                }),
            )
            .finally(() => {
                if (fileInput.current) {
                    fileInput.current.value = '';
                }
            });
    };

    return (
        <>
            <input
                ref={fileInput}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="hidden"
                onChange={(event) => {
                    const file = event.target.files?.[0];

                    if (file) {
                        upload(file);
                    }
                }}
            />
            <Toggle
                size="sm"
                aria-label="Add image"
                title="Add image"
                pressed={false}
                disabled={http.processing}
                onPressedChange={() => fileInput.current?.click()}
            >
                {http.processing ? <Spinner /> : <ImagePlus />}
            </Toggle>
        </>
    );
}

function Toolbar({
    editor,
    uploadUrl,
    maxKb,
}: {
    editor: Editor;
    uploadUrl: string;
    maxKb: number;
}) {
    const state = useEditorState({
        editor,
        selector: ({ editor: current }) => ({
            bold: current.isActive('bold'),
            italic: current.isActive('italic'),
            strike: current.isActive('strike'),
            code: current.isActive('code'),
            h2: current.isActive('heading', { level: 2 }),
            h3: current.isActive('heading', { level: 3 }),
            bullet: current.isActive('bulletList'),
            ordered: current.isActive('orderedList'),
            quote: current.isActive('blockquote'),
            codeBlock: current.isActive('codeBlock'),
            link: current.isActive('link'),
            canUndo: current.can().undo(),
            canRedo: current.can().redo(),
        }),
    });
    const run = () => editor.chain().focus();

    return (
        <div
            role="toolbar"
            aria-label="Formatting"
            className="flex flex-wrap items-center gap-1 border-b p-1.5"
        >
            <ToolbarToggle
                icon={Heading2}
                label="Heading"
                pressed={state.h2}
                onPress={() => run().toggleHeading({ level: 2 }).run()}
            />
            <ToolbarToggle
                icon={Heading3}
                label="Subheading"
                pressed={state.h3}
                onPress={() => run().toggleHeading({ level: 3 }).run()}
            />
            <Separator orientation="vertical" className="mx-1 h-5" />
            <ToolbarToggle
                icon={Bold}
                label="Bold"
                pressed={state.bold}
                onPress={() => run().toggleBold().run()}
            />
            <ToolbarToggle
                icon={Italic}
                label="Italic"
                pressed={state.italic}
                onPress={() => run().toggleItalic().run()}
            />
            <ToolbarToggle
                icon={Strikethrough}
                label="Strikethrough"
                pressed={state.strike}
                onPress={() => run().toggleStrike().run()}
            />
            <ToolbarToggle
                icon={Code}
                label="Inline code"
                pressed={state.code}
                onPress={() => run().toggleCode().run()}
            />
            <LinkButton editor={editor} active={state.link} />
            <Separator orientation="vertical" className="mx-1 h-5" />
            <ToolbarToggle
                icon={List}
                label="Bulleted list"
                pressed={state.bullet}
                onPress={() => run().toggleBulletList().run()}
            />
            <ToolbarToggle
                icon={ListOrdered}
                label="Numbered list"
                pressed={state.ordered}
                onPress={() => run().toggleOrderedList().run()}
            />
            <ToolbarToggle
                icon={Quote}
                label="Quote"
                pressed={state.quote}
                onPress={() => run().toggleBlockquote().run()}
            />
            <ToolbarToggle
                icon={SquareCode}
                label="Code block"
                pressed={state.codeBlock}
                onPress={() => run().toggleCodeBlock().run()}
            />
            <ToolbarToggle
                icon={Minus}
                label="Divider"
                onPress={() => run().setHorizontalRule().run()}
            />
            <ImageButton editor={editor} uploadUrl={uploadUrl} maxKb={maxKb} />
            <Separator orientation="vertical" className="mx-1 h-5" />
            <ToolbarToggle
                icon={Undo2}
                label="Undo"
                disabled={!state.canUndo}
                onPress={() => run().undo().run()}
            />
            <ToolbarToggle
                icon={Redo2}
                label="Redo"
                disabled={!state.canRedo}
                onPress={() => run().redo().run()}
            />
        </div>
    );
}

/**
 * The post body. Markdown is the only format: the Rich text tab edits it through Tiptap and the Markdown tab edits the
 * text itself. Switching tabs carries the text across. `onChange` gets Markdown only when the writer changes something,
 * so opening a post never marks it as changed. `label` sits on the left of the tab row.
 */
export function MarkdownEditor({
    id,
    label,
    value,
    onChange,
    uploadUrl,
    imageMaxKb,
    invalid,
}: {
    id: string;
    label: ReactNode;
    value: string;
    onChange: (markdown: string) => void;
    uploadUrl: string;
    imageMaxKb: number;
    invalid?: boolean;
}) {
    const [mode, setMode] = useState<Mode>('rich');
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                link: { openOnClick: false, autolink: true },
            }),
            Image,
            Markdown,
        ],
        content: value,
        contentType: 'markdown',
        immediatelyRender: false,
        editorProps: {
            attributes: {
                id,
                class: 'typeset typeset-blog min-h-96 px-4 py-3 outline-none',
                'aria-label': 'Post text',
                ...(invalid ? { 'aria-invalid': 'true' } : {}),
            },
        },
        onUpdate: ({ editor: current }) => onChange(current.getMarkdown()),
    });

    const switchTo = (next: Mode) => {
        if (next === 'rich' && editor) {
            editor.commands.setContent(value, {
                contentType: 'markdown',
                emitUpdate: false,
            });
        }

        setMode(next);
    };

    return (
        <div className="flex flex-col gap-2">
            <div className="flex items-center justify-between gap-3">
                {label}
                <Tabs
                    value={mode}
                    onValueChange={(next) => switchTo(next as Mode)}
                >
                    <TabsList>
                        <TabsTrigger value="rich">Rich text</TabsTrigger>
                        <TabsTrigger value="markdown">Markdown</TabsTrigger>
                    </TabsList>
                </Tabs>
            </div>
            {mode === 'rich' ? (
                <div
                    className="overflow-hidden rounded-lg border bg-background aria-invalid:border-destructive"
                    aria-invalid={invalid}
                >
                    {editor ? (
                        <>
                            <Toolbar
                                editor={editor}
                                uploadUrl={uploadUrl}
                                maxKb={imageMaxKb}
                            />
                            <EditorContent editor={editor} />
                        </>
                    ) : (
                        <div className="flex min-h-96 items-center justify-center">
                            <Spinner />
                        </div>
                    )}
                </div>
            ) : (
                <Textarea
                    id={id}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    rows={24}
                    className="font-mono text-sm"
                    aria-label="Post text in Markdown"
                    aria-invalid={invalid}
                />
            )}
        </div>
    );
}
