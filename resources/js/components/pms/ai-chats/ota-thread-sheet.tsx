import { Link, useForm } from '@inertiajs/react';
import { MessageCircle, Paperclip } from 'lucide-react';
import type { FormEvent } from 'react';
import { timeAgo } from '@/components/pms/ai-chats/ai-threads-table';
import { OtaThreadStatus } from '@/components/pms/ai-chats/ota-threads-table';
import { Button } from '@/components/ui/button';
import {
    Conversation,
    ConversationContent,
    ConversationEmptyState,
} from '@/components/ui/conversation';
import { Field, FieldError } from '@/components/ui/field';
import { Message, MessageContent } from '@/components/ui/message';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { reply } from '@/routes/ai-chats/ota';

type Thread = App.Data.Channels.Messages.ChannelThreadData;

/**
 * One OTA guest chat: every message, the reservation, and a reply box for staff who may reply. The reply goes to the
 * guest on the OTA. The AI assistant never answers here.
 */
export function OtaThreadSheet({
    thread,
    onClose,
}: {
    thread: Thread | null;
    onClose: () => void;
}) {
    const form = useForm({ body: '' });

    const send = (event: FormEvent) => {
        event.preventDefault();

        if (!thread) {
            return;
        }

        form.post(reply.url({ thread: thread.row.id }), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <Sheet
            open={thread !== null}
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
        >
            <SheetContent className="gap-0 data-[side=right]:md:max-w-xl">
                {thread && (
                    <>
                        <SheetHeader className="border-b">
                            <div className="flex items-center gap-2 pr-8">
                                <SheetTitle className="truncate">
                                    {thread.row.guestName ?? 'Guest'}
                                </SheetTitle>
                                <OtaThreadStatus row={thread.row} />
                            </div>
                            <SheetDescription>
                                {thread.row.channel}
                                {thread.row.lastMessageAt &&
                                    ` · last message ${timeAgo(thread.row.lastMessageAt)} ago`}
                            </SheetDescription>
                            {thread.row.reservationReference &&
                                (thread.row.reservationUrl ? (
                                    <Link
                                        href={thread.row.reservationUrl}
                                        className="w-fit text-sm underline underline-offset-4"
                                    >
                                        Reservation{' '}
                                        {thread.row.reservationReference}
                                    </Link>
                                ) : (
                                    <span className="text-sm">
                                        Reservation{' '}
                                        {thread.row.reservationReference}
                                    </span>
                                ))}
                        </SheetHeader>

                        <Conversation className="min-h-0 flex-1">
                            <ConversationContent>
                                {thread.purged ||
                                thread.messages.length === 0 ? (
                                    <ConversationEmptyState
                                        icon={<MessageCircle />}
                                        title="No messages"
                                        description={
                                            thread.purged
                                                ? 'The messages were deleted 90 days after the stay.'
                                                : 'This chat has no messages yet.'
                                        }
                                    />
                                ) : (
                                    thread.messages.map((message) => (
                                        <Message
                                            key={message.id}
                                            from={
                                                message.sender === 'property'
                                                    ? 'user'
                                                    : 'assistant'
                                            }
                                        >
                                            <MessageContent>
                                                <span className="text-xs text-muted-foreground">
                                                    {message.sender ===
                                                        'property' &&
                                                    message.sentBy
                                                        ? message.sentBy
                                                        : message.senderLabel}{' '}
                                                    · {timeAgo(message.sentAt)}{' '}
                                                    ago
                                                </span>
                                                {message.body && (
                                                    <p className="whitespace-pre-wrap">
                                                        {message.body}
                                                    </p>
                                                )}
                                                {message.attachmentCount >
                                                    0 && (
                                                    <span className="flex items-center gap-1 text-xs text-muted-foreground">
                                                        <Paperclip className="size-3" />
                                                        {message.attachmentCount ===
                                                        1
                                                            ? '1 attachment. Open it on the OTA extranet.'
                                                            : `${message.attachmentCount} attachments. Open them on the OTA extranet.`}
                                                    </span>
                                                )}
                                            </MessageContent>
                                        </Message>
                                    ))
                                )}
                            </ConversationContent>
                        </Conversation>

                        {thread.canReply && (
                            <SheetFooter className="border-t">
                                <form
                                    onSubmit={send}
                                    className="flex flex-col gap-2"
                                >
                                    <Field data-invalid={!!form.errors.body}>
                                        <Textarea
                                            value={form.data.body}
                                            onChange={(event) =>
                                                form.setData(
                                                    'body',
                                                    event.target.value,
                                                )
                                            }
                                            placeholder={`Reply to the guest on ${thread.row.channel}`}
                                            aria-label="Reply"
                                            rows={3}
                                            maxLength={5000}
                                        />
                                        <FieldError>
                                            {form.errors.body}
                                        </FieldError>
                                    </Field>
                                    <div className="flex justify-end">
                                        <Button
                                            type="submit"
                                            disabled={
                                                form.processing ||
                                                form.data.body.trim() === ''
                                            }
                                        >
                                            {form.processing && (
                                                <Spinner data-icon="inline-start" />
                                            )}
                                            Send
                                        </Button>
                                    </div>
                                </form>
                            </SheetFooter>
                        )}
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
