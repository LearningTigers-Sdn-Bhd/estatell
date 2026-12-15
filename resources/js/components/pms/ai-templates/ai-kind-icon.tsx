import {
    ClipboardList,
    GitBranch,
    GitMerge,
    InfinityIcon,
    MessageCircleQuestion,
    MessagesSquare,
    MoveRight,
    Wrench,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/** The icon and colour of each trigger and block kind. Swatch colours, as a status tone would read as a problem. */
const kindIcons = new Map<string, { icon: LucideIcon; color: string }>([
    ['always', { icon: InfinityIcon, color: 'text-swatch-green' }],
    ['when', { icon: MessageCircleQuestion, color: 'text-swatch-blue' }],
    ['step', { icon: MoveRight, color: 'text-swatch-teal' }],
    ['if', { icon: GitBranch, color: 'text-swatch-amber' }],
    ['merge', { icon: GitMerge, color: 'text-swatch-gray' }],
    ['tool', { icon: Wrench, color: 'text-swatch-violet' }],
    ['need', { icon: ClipboardList, color: 'text-swatch-orange' }],
    ['chat_channel', { icon: MessagesSquare, color: 'text-swatch-pink' }],
]);

/** The plain coloured icon before the name of a trigger or block. Always next to its name, so it is not read aloud. */
export function AiKindIcon({
    kind,
    className,
}: {
    kind: string;
    className?: string;
}) {
    const found = kindIcons.get(kind);

    if (!found) {
        return null;
    }

    const { icon: Icon, color } = found;

    return (
        <Icon aria-hidden className={cn('size-4 shrink-0', color, className)} />
    );
}
