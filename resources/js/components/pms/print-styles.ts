/** The body size of the PDF in points. Every other size is a step from it, close to `pdf/layout.blade.php`. */
const bodyPoints: Record<App.Enums.PdfFontSize, number> = {
    small: 8,
    medium: 9,
    large: 10.5,
};

/** Browser pixels per PDF point in a preview. */
const PIXELS_PER_POINT = 1.25;

/** The fonts and the text sizes of a PDF as inline styles: they come from the settings, so no class can hold them. */
export function documentStyles({
    fontSize,
    headingFamily,
    bodyFamily,
}: {
    fontSize: App.Enums.PdfFontSize;
    headingFamily?: string;
    bodyFamily?: string;
}) {
    const body = bodyPoints[fontSize];
    const size = (points: number) => `${(body + points) * PIXELS_PER_POINT}px`;
    const family = (name?: string) =>
        name ? `'${name}', sans-serif` : undefined;

    return {
        body: {
            fontFamily: family(bodyFamily),
            fontSize: size(0),
            lineHeight: 1.4,
        },
        small: { fontSize: size(-1) },
        label: { fontSize: size(-1.5) },
        /** The terms of the registration card print smaller than its body. */
        terms: { fontSize: size(-1.5), lineHeight: 1.5 },
        termsHeading: { fontSize: size(-0.5) },
        overline: { fontSize: size(-2) },
        heading: {
            fontFamily: family(headingFamily),
            fontSize: size(2),
            lineHeight: 1.2,
        },
        title: {
            fontFamily: family(headingFamily),
            // The PDF title is 7 pt above the body, too big for the narrow rail.
            fontSize: size(4),
            lineHeight: 1.2,
        },
    };
}
