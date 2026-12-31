import type { EnumOption } from '@/components/pms/enum-select';
import { SearchableSelect } from '@/components/pms/searchable-select';

/** A guide or boat as the pickers show it. */
export type CrewItem = { id: number; label: string; active: boolean };

/** A change to a session's crew: only the picks given change, the rest stay. */
export type CrewChange = Partial<{
    guideId: number | null;
    boatmanId: number | null;
    boatId: number | null;
}>;

/** The Select value for "Not set". */
const NOT_SET = 'none';

/** The available items, plus the one already picked when it has since been turned off. */
function pickOptions(items: CrewItem[], pickedId: number | null): EnumOption[] {
    return [
        { value: NOT_SET, label: 'Not set' },
        ...items
            .filter((item) => item.active || item.id === pickedId)
            .map((item) => ({ value: String(item.id), label: item.label })),
    ];
}

/**
 * The guide or boat of one activity session. An activity that needs the crew gets the Select (or the name, without
 * `facilities.book`). One that does not shows "—", or the name of a pick made before the need was turned off, so
 * nothing assigned is hidden. Shared by the Day view and the Session Sheet.
 * See docs/33-facilities/07-activities.md#day-view.
 */
export function ActivityCrewCell({
    label,
    needed,
    canAssign,
    items,
    pickedId,
    className,
    onPick,
}: {
    label: string;
    needed: boolean;
    canAssign: boolean;
    items: CrewItem[];
    pickedId: number | null;
    className?: string;
    onPick: (id: number | null) => void;
}) {
    const name = items.find((item) => item.id === pickedId)?.label;

    if (!needed || !canAssign) {
        return <>{name ?? (needed ? 'Not set' : '—')}</>;
    }

    return (
        <SearchableSelect
            aria-label={label}
            className={className}
            options={pickOptions(items, pickedId)}
            value={pickedId === null ? NOT_SET : String(pickedId)}
            onValueChange={(value) =>
                onPick(value === NOT_SET ? null : Number(value))
            }
            clearable={false}
        />
    );
}
