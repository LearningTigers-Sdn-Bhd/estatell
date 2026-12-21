import { Contact, Inbox, MessageCircle, MessagesSquare } from 'lucide-react';
import type { ReactNode } from 'react';
import type { TabLink } from '@/components/pms/tab-links';
import { Badge } from '@/components/ui/badge';
import { all, index } from '@/routes/ai-chats';
import { index as contactsIndex } from '@/routes/ai-chats/contacts';
import { index as otaIndex } from '@/routes/ai-chats/ota';

/** Which parts of the inbox the property has: the AI chats (AI assistant on) and the OTA messages (Channel Manager on). */
export type ChatInbox = { ai: boolean; ota: boolean };

function withCount(label: string, count: number): ReactNode {
    return (
        <span className="flex items-center gap-2">
            {label}
            {count > 0 && (
                <Badge variant="secondary" className="tabular-nums">
                    {count}
                </Badge>
            )}
        </span>
    );
}

/**
 * The tabs of the Chat handovers inbox: Handed over, All and Contacts with the AI assistant on, and OTA messages with
 * the Channel Manager on. Handed over shows how many chats wait for the front desk, OTA messages how many guests wait
 * for a reply (when the page knows it).
 */
export function aiChatTabs(
    handedOverCount: number,
    inbox: ChatInbox = { ai: true, ota: false },
    otaWaitingCount = 0,
): TabLink[] {
    return [
        ...(inbox.ai
            ? [
                  {
                      value: 'handed-over',
                      label: withCount('Handed over', handedOverCount),
                      title: 'Handed over',
                      icon: Inbox,
                      href: index(),
                  },
                  {
                      value: 'all',
                      label: 'All',
                      icon: MessagesSquare,
                      href: all(),
                  },
                  {
                      value: 'contacts',
                      label: 'Contacts',
                      icon: Contact,
                      href: contactsIndex(),
                  },
              ]
            : []),
        ...(inbox.ota
            ? [
                  {
                      value: 'ota',
                      label: withCount('OTA messages', otaWaitingCount),
                      title: 'OTA messages',
                      icon: MessageCircle,
                      href: otaIndex(),
                  },
              ]
            : []),
    ];
}
