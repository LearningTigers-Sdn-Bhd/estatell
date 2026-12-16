/**
 * What a date change does to the stay's activity bookings and dated add-ons, from the Change dates preview
 * (`stayEffects`): "River cruise · 16 Oct moves to 19 Oct". Shows nothing when nothing changes. Used by Change dates on
 * the reservation page and by the Stay View dates dialog.
 */
export function StayEffectsList({ lines }: { lines: string[] }) {
    if (lines.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-1 text-sm">
            <span className="font-medium">Activities and add-ons</span>
            <ul className="flex flex-col gap-0.5 text-muted-foreground">
                {lines.map((line) => (
                    <li key={line}>{line}</li>
                ))}
            </ul>
        </div>
    );
}
