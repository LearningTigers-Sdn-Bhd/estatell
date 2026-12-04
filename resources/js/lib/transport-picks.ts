/**
 * The rules of the type-or-create vehicle and crew pickers: what is listed for the typed text, when the last row offers
 * **+ Add "…"** or **Turn on "…"**, and what a pick sends. Names match with case and outer spaces ignored, as
 * `AddPickedNames` does on the server. See docs/24-transportation/05-vehicles-crew.md#add-by-name.
 */

/** A vehicle or crew member the picker knows, turned off ones included so a typed name can turn them back on. */
export type TransportPickOption = {
    id: number;
    name: string;
    /** A muted second line, for example a phone or the seats. */
    description?: string;
    active: boolean;
};

/** What staff picked: a listed row (`id`), or a name to find or add when the form saves (`id` null). */
export type TransportPick = { id: number | null; name: string };

/** Whether a pick is on the list, a new name, or the name of a turned-off row that saving turns back on. */
export type TransportPickStatus = 'listed' | 'new' | 'turn-on';

/** One row of the picker's menu. */
export type TransportPickerItem = {
    key: string;
    kind: 'option' | 'add' | 'turn-on';
    pick: TransportPick;
    label: string;
    description?: string;
};

/** How names are matched: lower case, without outer spaces. */
export function nameKey(name: string): string {
    return name.trim().toLowerCase();
}

/** The key the Combobox compares rows and values by. */
export function pickKey(pick: TransportPick): string {
    return pick.id === null ? `name:${nameKey(pick.name)}` : `id:${pick.id}`;
}

export function pickStatus(
    pick: TransportPick,
    options: TransportPickOption[],
): TransportPickStatus {
    if (pick.id !== null) {
        return 'listed';
    }

    return options.some(
        (option) =>
            !option.active && nameKey(option.name) === nameKey(pick.name),
    )
        ? 'turn-on'
        : 'new';
}

/**
 * The menu for the typed `query`: the available rows whose name contains it (a picked row that is off stays listed),
 * then **+ Add "…"** when no row has exactly that name, or **Turn on "…"** when only a turned-off row has it. `hidden`
 * rows are left out, for example a boat already on another sailing at that time; a hidden name is never offered as new.
 */
export function pickerItems(
    query: string,
    options: TransportPickOption[],
    picked: TransportPick[],
    hidden: (id: number) => boolean = () => false,
): TransportPickerItem[] {
    const text = nameKey(query);
    const pickedIds = new Set(picked.map((pick) => pick.id));
    const items: TransportPickerItem[] = options
        .filter((option) => option.active || pickedIds.has(option.id))
        .filter((option) => !hidden(option.id) || pickedIds.has(option.id))
        .filter((option) => text === '' || nameKey(option.name).includes(text))
        .map((option) => ({
            key: `id:${option.id}`,
            kind: 'option',
            pick: { id: option.id, name: option.name },
            label: option.active ? option.name : `${option.name} (unavailable)`,
            description: option.description,
        }));
    const pickedNames = picked.filter((pick) => pick.id === null);
    items.push(
        ...pickedNames
            .filter((pick) => text === '' || nameKey(pick.name).includes(text))
            .map((pick): TransportPickerItem => ({
                key: pickKey(pick),
                kind: 'option',
                pick,
                label: pick.name,
            })),
    );

    if (text === '') {
        return items;
    }

    const exact = options.filter((option) => nameKey(option.name) === text);
    const alreadyPicked = pickedNames.some(
        (pick) => nameKey(pick.name) === text,
    );

    if (alreadyPicked || exact.some((option) => option.active)) {
        return items;
    }

    const off = exact.find((option) => !option.active);
    const name = off?.name ?? query.trim();

    return [
        ...items,
        {
            key: `name:${text}`,
            kind: off ? 'turn-on' : 'add',
            pick: { id: null, name },
            label: off ? `Turn on "${name}"` : `Add "${name}"`,
        },
    ];
}

/** The id and name fields one pick sends: the id for a listed row, else the name. */
export function pickFields(pick: TransportPick | null): {
    id: number | null;
    name: string | null;
} {
    return {
        id: pick?.id ?? null,
        name: pick && pick.id === null ? pick.name : null,
    };
}

/** The ids and names several picks send. */
export function picksFields(picks: TransportPick[]): {
    ids: number[];
    names: string[];
} {
    return {
        ids: picks.flatMap((pick) => (pick.id === null ? [] : [pick.id])),
        names: picks.flatMap((pick) => (pick.id === null ? [pick.name] : [])),
    };
}

/** The pick of a stored id, for a form's first value. */
export function pickOf(
    id: number | null,
    options: TransportPickOption[],
): TransportPick | null {
    const option =
        id === null ? undefined : options.find((row) => row.id === id);

    return option ? { id: option.id, name: option.name } : null;
}
