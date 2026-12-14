/**
 * The blog's brand background: a soft `chart-1` glow from the top right and a faint 1px grid that fades out from the
 * same corner. Lay it inside a `relative` (or `absolute`) brand-forest box with `overflow-hidden`; it fills the box.
 * `sm` is the card tile grid, `lg` the post header grid.
 */
export function BrandGrid({
    size = 'sm',
    className = '',
}: {
    size?: 'sm' | 'lg';
    className?: string;
}) {
    return (
        <div aria-hidden="true" className={`absolute inset-0 ${className}`}>
            <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_top_right,var(--color-chart-1),transparent_65%)] opacity-30" />
            <div
                className={`absolute inset-0 bg-[linear-gradient(to_right,var(--color-foreground)_1px,transparent_1px),linear-gradient(to_bottom,var(--color-foreground)_1px,transparent_1px)] [mask-image:radial-gradient(ellipse_at_top_right,black,transparent_75%)] opacity-15 ${size === 'lg' ? 'bg-size-[3rem_3rem]' : 'bg-size-[1.5rem_1.5rem]'}`}
            />
        </div>
    );
}
