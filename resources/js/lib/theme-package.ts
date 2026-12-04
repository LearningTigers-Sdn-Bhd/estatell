/**
 * Sets a theme package's colours on an element through `data-base` and `data-theme`, or removes them so the default
 * colours show. The CSS is in `resources/css/theme-packages.css`. See docs/02-property/06-appearance.md.
 */
export function applyThemePackage(
    element: HTMLElement,
    themePackage: App.Data.Property.ThemePackageData | null | undefined,
): void {
    if (!themePackage) {
        delete element.dataset.base;
        delete element.dataset.theme;

        return;
    }

    element.dataset.base = themePackage.baseColor;
    element.dataset.theme = themePackage.themeColor;
}
