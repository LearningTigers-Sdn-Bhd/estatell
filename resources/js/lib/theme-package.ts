/**
 * Sets a theme package's colours on an element through `data-base`, `data-theme` and `data-contrast`, or removes them so the default
 * colours show. The CSS is in `resources/css/theme-packages.css`. See docs/02-property/06-appearance.md.
 */
export function applyThemePackage(
    element: HTMLElement,
    themePackage: App.Data.Property.ThemePackageData | null | undefined,
): void {
    if (!themePackage) {
        delete element.dataset.base;
        delete element.dataset.theme;
        delete element.dataset.contrast;

        return;
    }

    element.dataset.base = themePackage.baseColor;
    element.dataset.theme = themePackage.themeColor;

    if (themePackage.highContrast) {
        element.dataset.contrast = 'high';
    } else {
        delete element.dataset.contrast;
    }
}
