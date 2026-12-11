import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Switch } from '@/components/ui/switch';
import { reminder } from '@/routes/settings/emails';

type Row = { value: string; label: string; reminder_enabled: boolean | null };

/**
 * The on/off switch of a reminder on Settings › Emails. It flips at once and follows the server's answer, which also
 * shows a toast. It sits above the row's link, so pressing it does not open the editor.
 */
export function GuestEmailReminderSwitch({ email }: { email: Row }) {
    const [saving, setSaving] = useState(false);

    function save(enabled: boolean) {
        router
            .optimistic<{ emails: Row[] }>((props) => ({
                emails: props.emails.map((row) =>
                    row.value === email.value
                        ? { ...row, reminder_enabled: enabled }
                        : row,
                ),
            }))
            .put(
                reminder.url({ email: email.value }),
                { enabled },
                {
                    async: true,
                    preserveScroll: true,
                    preserveState: true,
                    onStart: () => setSaving(true),
                    onFinish: () => setSaving(false),
                },
            );
    }

    return (
        <Switch
            size="sm"
            className="relative z-10"
            checked={email.reminder_enabled === true}
            disabled={saving}
            aria-label={`Turn ${email.label} ${email.reminder_enabled ? 'off' : 'on'}`}
            onCheckedChange={save}
        />
    );
}
