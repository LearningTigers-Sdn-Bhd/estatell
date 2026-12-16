import { HttpResponseError } from '@inertiajs/core';
import { router, useHttp } from '@inertiajs/react';
import { MessageCircle, SendHorizontal } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import {
    Conversation,
    ConversationContent,
    ConversationEmptyState,
    ConversationScrollButton,
} from '@/components/ui/conversation';
import {
    InputGroup,
    InputGroupAddon,
    InputGroupButton,
    InputGroupTextarea,
} from '@/components/ui/input-group';
import {
    Message,
    MessageContent,
    MessageResponse,
} from '@/components/ui/message';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import { clear, send } from '@/routes/admin/ai-templates/test-chat';
import { create } from '@/routes/admin/ai-templates/tests';

type Template = App.Data.AiAssistant.AiTemplateTestsData;

type Entry =
    | { from: 'guest'; text: string }
    | { from: 'ai'; text: string; tools: string[] };

type Payload = { place: string; text: string; chat: string | null };
type Answer = { chat: string; reply: string; tools: string[] };

const MAX_LENGTH = 2000;
const WHATSAPP = 'api';

/** What the server says about a failed message, and the chat it belongs to when it has started. */
function failure(error: unknown): { message: string; chat?: string } {
    const fallback = 'We could not send that. Try again in a moment.';

    if (!(error instanceof HttpResponseError)) {
        return { message: fallback };
    }

    try {
        const body = (
            typeof error.response.data === 'string'
                ? JSON.parse(error.response.data)
                : error.response.data
        ) as { message?: string; chat?: string };

        return { message: body.message || fallback, chat: body.chat };
    } catch {
        return { message: fallback };
    }
}

function ToolLines({ tools }: { tools: string[] }) {
    return (
        <ul className="flex flex-col gap-0.5 text-xs text-muted-foreground">
            {tools.length === 0 ? (
                <li>No tool called</li>
            ) : (
                tools.map((tool, index) => <li key={index}>Used: {tool}</li>)
            )}
        </ul>
    );
}

/**
 * The test chat: the admin writes as a guest to the hidden test hotel, and the AI answers with the template's saved
 * rules. Each reply comes whole, with the tools it used above it. Another place starts a new chat, and so does a
 * reload. See docs/35-ai-assistant/08-ai-templates-admin.md#test-chat.
 */
export function AiTestChat({ template }: { template: Template }) {
    const [place, setPlace] = useState(template.places[0]?.value ?? '');
    const [chat, setChat] = useState<string | null>(null);
    const [entries, setEntries] = useState<Entry[]>([]);
    const [text, setText] = useState('');
    const [error, setError] = useState<string | null>(null);
    const message = useHttp<Payload, Answer>({ place, text: '', chat: null });
    const removal = useHttp<Record<string, never>, { deleted: boolean }>({});
    const busy = message.processing;
    const locked = busy || !template.hasKey;

    function submit(event?: FormEvent) {
        event?.preventDefault();
        const guestText = text.trim();

        if (guestText === '' || locked) {
            return;
        }

        setText('');
        setError(null);
        setEntries((current) => [
            ...current,
            { from: 'guest', text: guestText },
        ]);
        message.transform(() => ({ place, text: guestText, chat }));
        // The url goes with each call: `useHttp` keeps the one from its first render.
        message
            .submit('post', send.url(template.id))
            .then((answer) => {
                setChat(answer.chat);
                setEntries((current) => [
                    ...current,
                    { from: 'ai', text: answer.reply, tools: answer.tools },
                ]);
            })
            .catch((reason: unknown) => {
                const failed = failure(reason);
                setError(failed.message);
                setChat((current) => failed.chat ?? current);
            });
    }

    function startAgain() {
        if (chat !== null) {
            // A chat that is not deleted here goes a day later, when someone starts a new one.
            removal
                .submit('delete', clear.url({ aiTemplate: template.id, chat }))
                .catch(() => undefined);
        }

        setChat(null);
        setEntries([]);
        setError(null);
    }

    /** Opens the case page, which reads the chat back from the server. The chat itself is not changed. */
    function saveAsTestCase() {
        if (chat !== null) {
            router.visit(create.url(template.id, { query: { chat } }));
        }
    }

    function onKeyDown(event: KeyboardEvent<HTMLTextAreaElement>) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            submit();
        }
    }

    return (
        <section
            aria-labelledby="test-chat-title"
            className="flex h-full min-h-0 flex-col"
        >
            <header className="flex items-start justify-between gap-3 border-b p-4">
                <div className="flex min-w-0 flex-col gap-0.5">
                    <h2 id="test-chat-title" className="text-sm font-medium">
                        Test chat
                    </h2>
                    <p className="text-xs text-muted-foreground">
                        {template.testsDraft
                            ? 'Tests the saved draft on a test hotel.'
                            : `Tests v${template.liveNumber}, the live version, on a test hotel.`}
                    </p>
                </div>
                <Select
                    items={template.places}
                    value={place}
                    disabled={busy}
                    onValueChange={(next) => {
                        if (next !== place) {
                            setPlace(next as string);
                            startAgain();
                        }
                    }}
                >
                    <SelectTrigger size="sm" aria-label="Where the guest chats">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectGroup>
                            {template.places.map((option) => (
                                <SelectItem
                                    key={option.value}
                                    value={option.value}
                                >
                                    {option.label}
                                </SelectItem>
                            ))}
                        </SelectGroup>
                    </SelectContent>
                </Select>
            </header>

            <Conversation className="min-h-0 flex-1">
                <ConversationContent className="gap-5">
                    {entries.length === 0 && (
                        <ConversationEmptyState
                            icon={<MessageCircle />}
                            title="Write as a guest"
                            description={
                                template.hasKey
                                    ? 'Ask about a room, a price or the hotel. The hotel has rooms on the dates in the example below. Its links do not open.'
                                    : 'Set AI_EVAL_OPENAI_KEY on the server to run tests.'
                            }
                        />
                    )}
                    {entries.map((entry, index) =>
                        entry.from === 'guest' ? (
                            <Message key={index} from="user">
                                <MessageContent>
                                    <p className="whitespace-pre-wrap">
                                        {entry.text}
                                    </p>
                                </MessageContent>
                            </Message>
                        ) : (
                            <Message key={index} from="assistant">
                                <MessageContent>
                                    <ToolLines tools={entry.tools} />
                                    {place === WHATSAPP ? (
                                        <p className="break-words whitespace-pre-wrap">
                                            {entry.text}
                                        </p>
                                    ) : (
                                        <MessageResponse>
                                            {entry.text}
                                        </MessageResponse>
                                    )}
                                </MessageContent>
                            </Message>
                        ),
                    )}
                    {busy && (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Spinner />
                            Writing a reply
                        </p>
                    )}
                    {error && (
                        <p role="alert" className="text-sm text-destructive">
                            {error}
                        </p>
                    )}
                </ConversationContent>
                <ConversationScrollButton />
            </Conversation>

            <form onSubmit={submit} className="border-t p-4">
                {/* The group fades when any button in it is off. Here that must mean only that nobody can write. */}
                <InputGroup
                    className={cn(
                        template.hasKey &&
                            'has-disabled:bg-transparent has-disabled:opacity-100 dark:has-disabled:bg-input/30',
                    )}
                >
                    <InputGroupTextarea
                        aria-label="Guest message"
                        placeholder={`e.g. ${template.example}`}
                        value={text}
                        maxLength={MAX_LENGTH}
                        disabled={!template.hasKey}
                        onChange={(event) => setText(event.target.value)}
                        onKeyDown={onKeyDown}
                    />
                    <InputGroupAddon align="block-end">
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            disabled={busy || entries.length === 0}
                            onClick={startAgain}
                        >
                            Clear
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={
                                busy ||
                                !entries.some((entry) => entry.from === 'ai')
                            }
                            onClick={saveAsTestCase}
                        >
                            Save as test case
                        </Button>
                        <InputGroupButton
                            type="submit"
                            variant="default"
                            size="icon-sm"
                            className="ml-auto"
                            aria-label="Send"
                            disabled={locked || text.trim() === ''}
                            focusableWhenDisabled
                        >
                            {busy ? <Spinner /> : <SendHorizontal />}
                        </InputGroupButton>
                    </InputGroupAddon>
                </InputGroup>
            </form>
        </section>
    );
}
