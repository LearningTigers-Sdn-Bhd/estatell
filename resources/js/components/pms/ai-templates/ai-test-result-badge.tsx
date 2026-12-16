import { StatusBadge } from '@/components/pms/status-badge';

const OUTDATED: App.Data.Shared.BadgeData = {
    value: 'outdated',
    label: 'Before your last changes',
    tone: 'neutral',
};

/** The last result of a test case, or a grey label when the rules or the case were saved after it ran. */
export function AiTestResultBadge({
    result,
}: {
    result: App.Data.AiAssistant.AiTestResultData;
}) {
    return <StatusBadge status={result.isOutdated ? OUTDATED : result.badge} />;
}
