import { useHttp } from '@inertiajs/react';
import Image from '@tiptap/extension-image';
import { TaskItem, TaskList } from '@tiptap/extension-list';
import { TableKit } from '@tiptap/extension-table';
import { Markdown } from '@tiptap/markdown';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import { BubbleMenu } from '@tiptap/react/menus';
import type { Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Check,
    ChevronDown,
    Code,
    Heading2,
    Heading3,
    ImagePlus,
    Italic,
    Link2,
    List,
    ListChecks,
    ListOrdered,
    Maximize2,
    Minimize2,
    Minus,
    Pilcrow,
    Quote,
    Redo2,
    RemoveFormatting,
    SquareCode,
    Strikethrough,
    Table,
    Trash2,
    Undo2,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { Spinner } from '@/components/ui/spinner';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { toast } from '@/components/ui/toast';
import { Toggle } from '@/components/ui/toggle';
import { cn } from '@/lib/utils';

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

/** A thin line between groups of buttons, as tall as the icons. */
function ToolbarDivider() {
    return <span aria-hidden className="mx-1.5 h-4 w-px shrink-0 bg-border" />;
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
 * The alt text form inside the image menu. It is keyed by the selected image, so it starts from that image's alt text.
 * Markdown keeps the alt text inside `![...]`, so square brackets and line breaks are left out.
 */
function ImageAltForm({ editor, alt }: { editor: Editor; alt: string }) {
    const [value, setValue] = useState(alt);

    return (
        <form
            className="flex items-center gap-1"
            onSubmit={(event) => {
                event.preventDefault();
                editor
                    .chain()
                    .focus()
                    .updateAttributes('image', {
                        alt: value.replace(/[[\]\r\n]+/g, ' ').trim(),
                    })
                    .run();
            }}
        >
            <Input
                value={value}
                onChange={(event) => setValue(event.target.value)}
                placeholder="What the image shows"
                aria-label="Alt text"
                maxLength={200}
                className="h-7 w-64"
            />
            <Button
                type="submit"
                variant="ghost"
                size="icon-sm"
                aria-label="Save alt text"
                title="Save alt text"
                disabled={value === alt}
            >
                <Check />
            </Button>
        </form>
    );
}

/**
 * A small menu over the top right corner of an image when it is clicked: its alt text and Delete. Deleting takes the
 * image out of the text; the file goes on a later save (RemoveUnusedBlogPostImages).
 *
 * The menu lives in the editor's scroll box (the editor view's parent, `relative` so the menu scrolls with the text) and
 * sits inside the image, so a tall image or one at the top of the text never pushes it out of the box. It hides while
 * the image is scrolled out of view.
 */
function ImageMenu({ editor }: { editor: Editor }) {
    const [scrollBox, setScrollBox] = useState<HTMLElement | null>(null);

    // EditorContent mounts the view before this effect runs (this menu is rendered after it).
    useEffect(() => setScrollBox(editor.view.dom.parentElement), [editor]);

    const image = useEditorState({
        editor,
        selector: ({ editor: current }) =>
            current.isActive('image')
                ? {
                      pos: current.state.selection.from,
                      alt:
                          (current.getAttributes('image').alt as
                              | string
                              | undefined) ?? '',
                  }
                : null,
    });

    return (
        <BubbleMenu
            editor={editor}
            pluginKey="imageMenu"
            shouldShow={({ editor: current }) => current.isActive('image')}
            options={{
                placement: 'top-end',
                offset: { mainAxis: -44, crossAxis: -8 },
                flip: false,
                shift: { padding: 8 },
                hide: true,
                scrollTarget: scrollBox ?? undefined,
            }}
            className="z-10 flex items-center gap-1 rounded-lg bg-popover p-1 text-popover-foreground shadow-md ring-1 ring-foreground/10"
        >
            {image && (
                <>
                    <ImageAltForm
                        key={`${image.pos}:${image.alt}`}
                        editor={editor}
                        alt={image.alt}
                    />
                    <ToolbarDivider />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon-sm"
                        aria-label="Delete image"
                        title="Delete image"
                        onClick={() =>
                            editor.chain().focus().deleteSelection().run()
                        }
                    >
                        <Trash2 />
                    </Button>
                </>
            )}
        </BubbleMenu>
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
        const failed = (message?: string) =>
            toast.add({
                title:
                    message ??
                    'Upload failed. Check your connection and try again.',
                type: 'error',
            });

        // A refused file (422) resolves with no response and hands its messages to onError.
        http.post(uploadUrl, { onError: (errors) => failed(errors.image) })
            .then((response) => {
                if (!response) {
                    return;
                }

                editor
                    .chain()
                    .focus()
                    .setImage({
                        src: response.url,
                        alt: file.name.replace(/\.[^.]+$/, ''),
                    })
                    .run();
            })
            .catch(() => failed())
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

type TextStyle = 'paragraph' | 'heading' | 'subheading';

const TEXT_STYLES: { value: TextStyle; label: string; icon: LucideIcon }[] = [
    { value: 'paragraph', label: 'Paragraph', icon: Pilcrow },
    { value: 'heading', label: 'Heading', icon: Heading2 },
    { value: 'subheading', label: 'Subheading', icon: Heading3 },
];

/**
 * The style of the block the cursor is in. Paragraph turns a heading back into body text. In a list, quote or code
 * block it still shows the style of the text inside it.
 */
function TextStyleMenu({
    editor,
    current,
}: {
    editor: Editor;
    current: TextStyle;
}) {
    const active =
        TEXT_STYLES.find((style) => style.value === current) ?? TEXT_STYLES[0];
    const apply = (style: TextStyle) => {
        const chain = editor.chain().focus();

        if (style === 'paragraph') {
            chain.setParagraph().run();
        } else {
            chain.setHeading({ level: style === 'heading' ? 2 : 3 }).run();
        }
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Button
                        variant="ghost"
                        size="sm"
                        className="w-32 justify-between"
                        aria-label={`Text style: ${active.label}`}
                    />
                }
            >
                {active.label}
                <ChevronDown data-icon="inline-end" />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-44">
                {TEXT_STYLES.map((style) => (
                    <DropdownMenuItem
                        key={style.value}
                        onClick={() => apply(style.value)}
                    >
                        <style.icon />
                        {style.label}
                        {style.value === current && (
                            <Check className="ml-auto" />
                        )}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * Add a table, or change the one the cursor is in. A Markdown table has one header row and plain text cells, so the
 * menu offers rows and columns only, no merged cells.
 */
function TableMenu({ editor, inTable }: { editor: Editor; inTable: boolean }) {
    const run = () => editor.chain().focus();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger
                render={
                    <Toggle
                        size="sm"
                        aria-label="Table"
                        title="Table"
                        pressed={inTable}
                    />
                }
            >
                <Table />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start" className="w-48">
                <DropdownMenuItem
                    disabled={inTable}
                    onClick={() =>
                        run()
                            .insertTable({
                                rows: 3,
                                cols: 3,
                                withHeaderRow: true,
                            })
                            .run()
                    }
                >
                    Add table
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().addRowBefore().run()}
                >
                    Add row above
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().addRowAfter().run()}
                >
                    Add row below
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().addColumnBefore().run()}
                >
                    Add column left
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().addColumnAfter().run()}
                >
                    Add column right
                </DropdownMenuItem>
                <DropdownMenuSeparator />
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().deleteRow().run()}
                >
                    Delete row
                </DropdownMenuItem>
                <DropdownMenuItem
                    disabled={!inTable}
                    onClick={() => run().deleteColumn().run()}
                >
                    Delete column
                </DropdownMenuItem>
                <DropdownMenuItem
                    variant="destructive"
                    disabled={!inTable}
                    onClick={() => run().deleteTable().run()}
                >
                    Delete table
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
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
            textStyle: (current.isActive('heading', { level: 2 })
                ? 'heading'
                : current.isActive('heading', { level: 3 })
                  ? 'subheading'
                  : 'paragraph') as TextStyle,
            task: current.isActive('taskList'),
            table: current.isActive('table'),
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
            className="flex flex-wrap items-center gap-0.5 border-b px-2 py-1"
        >
            <TextStyleMenu editor={editor} current={state.textStyle} />
            <ToolbarDivider />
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
            <ToolbarDivider />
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
                icon={ListChecks}
                label="Task list"
                pressed={state.task}
                onPress={() => run().toggleTaskList().run()}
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
            <TableMenu editor={editor} inTable={state.table} />
            <ToolbarDivider />
            <ToolbarToggle
                icon={RemoveFormatting}
                label="Clear formatting"
                onPress={() => run().unsetAllMarks().clearNodes().run()}
            />
            <ToolbarDivider />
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
 * The words a reader sees in the Markdown: image and link addresses are left out, and so are tokens with no letter or
 * digit (list markers, `---`, `#`).
 */
function countWords(markdown: string): number {
    return markdown
        .replace(/!\[[^\]]*\]\([^)]*\)/g, ' ')
        .replace(/\]\([^)]*\)/g, ' ')
        .split(/\s+/)
        .filter((token) => /[\p{L}\p{N}]/u.test(token)).length;
}

function formatWords(count: number): string {
    return `${count.toLocaleString('en-MY')} ${count === 1 ? 'word' : 'words'}`;
}

/**
 * The post body. Markdown is the only format: the Rich text tab edits it through Tiptap and the Markdown tab edits the
 * text itself. Switching tabs carries the text across. `onChange` gets Markdown only when the writer changes something,
 * so opening a post never marks it as changed. `label` sits on the left of the tab row.
 *
 * Fullscreen covers the window with the editor, the text centred at the public page's 80ch measure. It is a layer in the
 * page (z-40), not the browser's fullscreen, so the toolbar menus and the Save bar (z-50) still show above it. Esc
 * leaves it, unless the Esc closed a menu first.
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
    const [fullscreen, setFullscreen] = useState(false);

    useEffect(() => {
        if (!fullscreen) {
            return;
        }

        // On window, so it runs after Base UI's document listener, which prevents the Esc that closes an open menu.
        const leave = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && !event.defaultPrevented) {
                setFullscreen(false);
            }
        };

        window.addEventListener('keydown', leave);

        return () => window.removeEventListener('keydown', leave);
    }, [fullscreen]);
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                link: { openOnClick: false, autolink: true },
                // Markdown has no underline, so the saved post would lose it.
                underline: false,
            }),
            Image,
            TaskList,
            TaskItem.configure({ nested: true }),
            // Markdown cannot keep column widths.
            TableKit.configure({ table: { resizable: false } }),
            Markdown.configure({ markedOptions: { gfm: true } }),
        ],
        content: value,
        contentType: 'markdown',
        immediatelyRender: false,
        editorProps: {
            attributes: {
                id,
                class: 'typeset typeset-blog min-h-full px-4 py-3 outline-none',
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
        <div
            className={cn(
                'flex flex-col gap-2',
                fullscreen
                    ? 'fixed inset-0 z-40 bg-background p-4'
                    : 'lg:min-h-0 lg:flex-1',
            )}
        >
            <div className="flex items-center justify-between gap-3">
                {label}
                <div className="flex items-center gap-2">
                    <Tabs
                        value={mode}
                        onValueChange={(next) => switchTo(next as Mode)}
                    >
                        <TabsList>
                            <TabsTrigger value="rich">Rich text</TabsTrigger>
                            <TabsTrigger value="markdown">Markdown</TabsTrigger>
                        </TabsList>
                    </Tabs>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        aria-label={
                            fullscreen ? 'Leave fullscreen' : 'Fullscreen'
                        }
                        title={
                            fullscreen ? 'Leave fullscreen (Esc)' : 'Fullscreen'
                        }
                        aria-pressed={fullscreen}
                        onClick={() => setFullscreen((open) => !open)}
                    >
                        {fullscreen ? <Minimize2 /> : <Maximize2 />}
                    </Button>
                </div>
            </div>
            <div
                className={cn(
                    'flex flex-col overflow-hidden rounded-lg border bg-background focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50 aria-invalid:border-destructive',
                    fullscreen
                        ? 'min-h-0 flex-1'
                        : 'h-[36rem] lg:h-auto lg:min-h-80 lg:flex-1',
                )}
                aria-invalid={invalid}
            >
                {mode === 'rich' ? (
                    editor ? (
                        <>
                            <Toolbar
                                editor={editor}
                                uploadUrl={uploadUrl}
                                maxKb={imageMaxKb}
                            />
                            <EditorContent
                                editor={editor}
                                className={cn(
                                    'relative min-h-0 flex-1 overflow-y-auto [&_img.ProseMirror-selectednode]:ring-3 [&_img.ProseMirror-selectednode]:ring-ring',
                                    fullscreen &&
                                        '[&_.ProseMirror]:mx-auto [&_.ProseMirror]:max-w-[80ch]',
                                )}
                            />
                            <ImageMenu editor={editor} />
                        </>
                    ) : (
                        <div className="flex flex-1 items-center justify-center">
                            <Spinner />
                        </div>
                    )
                ) : (
                    <Textarea
                        id={id}
                        value={value}
                        onChange={(event) => onChange(event.target.value)}
                        className={cn(
                            'min-h-0 flex-1 resize-none rounded-none border-0 font-mono text-sm shadow-none focus-visible:ring-0',
                            fullscreen && 'w-full max-w-[80ch] self-center',
                        )}
                        aria-label="Post text in Markdown"
                        aria-invalid={invalid}
                    />
                )}
                <div className="flex justify-end border-t px-3 py-1.5 text-xs text-muted-foreground tabular-nums">
                    {formatWords(countWords(value))}
                </div>
            </div>
        </div>
    );
}
