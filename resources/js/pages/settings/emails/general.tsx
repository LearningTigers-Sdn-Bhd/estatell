import { Head } from '@inertiajs/react';
import { AtSign, Save } from 'lucide-react';
import { useRef, useState } from 'react';
import { EmailSuggestionHint } from '@/components/pms/email-suggestion-hint';
import { OptionalBadge } from '@/components/pms/optional-badge';
import {
    GuestEmailsShell,
    guestEmailsBreadcrumbs,
} from '@/components/pms/settings/guest-emails-tabs';
import { SettingsSection } from '@/components/pms/settings-section';
import {
    Field,
    FieldDescription,
    FieldError,
    FieldLabel,
} from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { update } from '@/routes/settings/emails/general';

type Props = {
    sender: App.Data.Notifications.GuestEmailSenderSettingsData;
    hasEmailsTab: boolean;
    health: App.Data.Notifications.SendingHealthData;
};

/**
 * The reply-to field, with the quiet "Did you mean…?" hint. "Use it" fires an input event so the form sees the change.
 */
function ReplyToField({
    sender,
    error,
}: {
    sender: Props['sender'];
    error?: string;
}) {
    const [value, setValue] = useState(sender.replyTo ?? '');
    const input = useRef<HTMLInputElement>(null);

    return (
        <Field data-invalid={!!error}>
            <FieldLabel htmlFor="reply_to">
                Reply-to <OptionalBadge />
            </FieldLabel>
            <Input
                ref={input}
                id="reply_to"
                name="reply_to"
                type="email"
                maxLength={254}
                value={value}
                onChange={(event) => setValue(event.target.value)}
                placeholder={
                    sender.defaultReplyTo ?? 'e.g. frontdesk@yourhotel.com'
                }
                aria-invalid={!!error}
            />
            <FieldDescription>
                Guests' replies go here.
                {sender.defaultReplyTo
                    ? ` Empty means your contact email, ${sender.defaultReplyTo}.`
                    : ''}
            </FieldDescription>
            <EmailSuggestionHint
                email={value}
                onUse={(email) => {
                    setValue(email);
                    requestAnimationFrame(() =>
                        input.current?.dispatchEvent(
                            new Event('input', { bubbles: true }),
                        ),
                    );
                }}
            />
            <FieldError>{error}</FieldError>
        </Field>
    );
}

/**
 * Settings › Emails › General: who guest emails come from and where replies go, with Sending health in the rail.
 * The From address is set by Estatell from the booking website's slug. See docs/38-guest-emails/06-sending.md.
 */
export default function GuestEmailsGeneral({
    sender,
    hasEmailsTab,
    health,
}: Props) {
    return (
        <>
            <Head title="Emails" />
            <GuestEmailsShell
                activeTab="general"
                hasEmailsTab={hasEmailsTab}
                health={health}
            >
                <SettingsSection
                    guardUnsavedChanges
                    saveBar
                    form={update.form()}
                    title="Sender"
                    icon={AtSign}
                    description="Who guest emails come from and where replies go."
                    headerClassName="ps-2 pt-2"
                    submitLabel="Save"
                    submitIcon={Save}
                    contentClassName="grid gap-5 md:grid-cols-2"
                >
                    {(errors) => (
                        <>
                            <Field data-invalid={!!errors.sender_name}>
                                <FieldLabel htmlFor="sender_name">
                                    Sender name <OptionalBadge />
                                </FieldLabel>
                                <Input
                                    id="sender_name"
                                    name="sender_name"
                                    maxLength={70}
                                    defaultValue={sender.senderName ?? ''}
                                    placeholder={sender.defaultSenderName}
                                    aria-invalid={!!errors.sender_name}
                                />
                                <FieldDescription>
                                    The name guests see in their inbox. Empty
                                    means {sender.defaultSenderName}.
                                </FieldDescription>
                                <FieldError>{errors.sender_name}</FieldError>
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="sends_from">
                                    Sends from
                                </FieldLabel>
                                <Input
                                    id="sends_from"
                                    value={sender.sendsFrom}
                                    readOnly
                                />
                                <FieldDescription>
                                    Set by Estatell from your booking website
                                    address.
                                </FieldDescription>
                            </Field>
                            <ReplyToField
                                sender={sender}
                                error={errors.reply_to}
                            />
                        </>
                    )}
                </SettingsSection>
            </GuestEmailsShell>
        </>
    );
}

GuestEmailsGeneral.layout = (props: Props) => ({
    variant: 'fixed',
    breadcrumbs: guestEmailsBreadcrumbs('general', props.hasEmailsTab),
});
