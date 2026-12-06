import { Palette } from 'lucide-react';
import { useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';
import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/** Area items in the drawing's rail, the first one active: y position of the icon. */
const railItems = [30, 48, 66, 84];

/** The drawing's bars: x position, height and chart colour. */
const chartBars = [
    { x: 6, height: 6, fill: 'fill-chart-3' },
    { x: 26, height: 10, fill: 'fill-chart-4' },
    { x: 46, height: 14, fill: 'fill-chart-5' },
    { x: 66, height: 16, fill: 'fill-chart-3' },
    { x: 86, height: 11, fill: 'fill-chart-4' },
    { x: 106, height: 8, fill: 'fill-chart-5' },
];

/**
 * A small drawing of the staff app in a package's colours: the area rail with the logo and an active area, a header with a small
 * button, and a chart card. The `data-base`, `data-theme` and `data-contrast` attributes recolour only this drawing (see
 * `resources/css/theme-packages.css`). It is decoration: the button is a styled span, so it cannot be clicked or
 * focused inside the radio card.
 */
function ThemePackagePreview({
    themePackage,
}: {
    themePackage: App.Data.Property.ThemePackageData;
}) {
    return (
        <div
            aria-hidden
            data-base={themePackage.baseColor}
            data-theme={themePackage.themeColor}
            data-contrast={themePackage.highContrast ? 'high' : undefined}
            className="mt-2 flex h-20 overflow-hidden rounded-md border bg-background text-foreground"
        >
            <svg viewBox="0 0 32 112" className="h-full w-6 shrink-0 bg-rail">
                <rect
                    x="9"
                    y="6"
                    width="14"
                    height="14"
                    rx="3"
                    className="fill-rail-foreground opacity-90"
                />
                <rect
                    x="2"
                    y={railItems[0] - 4}
                    width="28"
                    height="17"
                    rx="3"
                    className="fill-rail-accent"
                />
                {railItems.map((y, index) => (
                    <g
                        key={y}
                        className={cn(
                            'fill-rail-foreground',
                            index > 0 && 'opacity-60',
                        )}
                    >
                        <rect x="12" y={y} width="8" height="7" rx="2" />
                        <rect x="8" y={y + 9} width="16" height="2" rx="1" />
                    </g>
                ))}
            </svg>
            <div className="flex min-w-0 flex-1 flex-col gap-1.5 p-1.5">
                <div className="flex items-center justify-between gap-2">
                    <span className="h-2 w-14 rounded-sm bg-muted-foreground/30" />
                    <span className={buttonVariants({ size: 'xs' })}>
                        Check in
                    </span>
                </div>
                <div className="flex min-h-0 flex-1 rounded-md border bg-card p-1">
                    <svg
                        viewBox="0 0 120 48"
                        preserveAspectRatio="none"
                        className="size-full"
                    >
                        <path
                            d="M0 22 C12 16 18 8 30 10 S48 24 60 20 S84 4 96 8 S112 14 120 6 L120 28 L0 28 Z"
                            className="fill-chart-1 opacity-50"
                        />
                        <path
                            d="M0 22 C12 16 18 8 30 10 S48 24 60 20 S84 4 96 8 S112 14 120 6"
                            fill="none"
                            strokeWidth="1.5"
                            vectorEffect="non-scaling-stroke"
                            className="stroke-chart-2"
                        />
                        {chartBars.map((bar) => (
                            <rect
                                key={bar.x}
                                x={bar.x}
                                y={48 - bar.height}
                                width="8"
                                height={bar.height}
                                rx="1"
                                className={bar.fill}
                            />
                        ))}
                    </svg>
                </div>
            </div>
        </div>
    );
}

/**
 * The theme package picker on Settings › Property › Appearance: one radio card per package, each with a preview.
 * See docs/02-property/06-appearance.md.
 */
export function ThemePackageField({
    themePackages,
    value,
    error,
}: {
    themePackages: App.Data.Property.ThemePackageData[];
    value: App.Enums.ThemePackage;
    error?: string;
}) {
    const [selected, setSelected] = useState<string>(value);

    return (
        <ChoiceCards
            id="theme_package"
            name="theme_package"
            legend="Theme"
            columns={4}
            value={selected}
            onValueChange={setSelected}
            error={error}
            choices={themePackages.map((themePackage) => ({
                value: themePackage.value,
                label: themePackage.label,
                description: themePackage.description,
                icon: Palette,
                content: <ThemePackagePreview themePackage={themePackage} />,
            }))}
        />
    );
}
