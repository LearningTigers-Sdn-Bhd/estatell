import { Palette } from 'lucide-react';
import { useState } from 'react';
import { ChoiceCards } from '@/components/pms/choice-cards';

/**
 * A small drawing of the staff app in a package's colours: the sidebar, a button and chart bars. The `data-base` and
 * `data-theme` attributes recolour only this drawing (see `resources/css/theme-packages.css`).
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
            className="mt-2 flex h-16 overflow-hidden rounded-md border bg-background"
        >
            <div className="w-6 border-e bg-sidebar" />
            <div className="flex flex-1 flex-col justify-between p-2">
                <div className="flex items-center gap-1.5">
                    <span className="h-2 w-8 rounded-sm bg-primary" />
                    <span className="h-2 w-6 rounded-sm bg-muted" />
                </div>
                <div className="flex items-end gap-1">
                    <span className="h-2 w-1.5 rounded-sm bg-chart-1" />
                    <span className="h-3 w-1.5 rounded-sm bg-chart-2" />
                    <span className="h-4 w-1.5 rounded-sm bg-chart-3" />
                    <span className="h-5 w-1.5 rounded-sm bg-chart-4" />
                    <span className="h-6 w-1.5 rounded-sm bg-chart-5" />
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
            columns={3}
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
