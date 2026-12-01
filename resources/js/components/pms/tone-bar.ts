/**
 * The border and the tint of each tone for a bar or card in a grid: the Timeline's stay bars and the Activity
 * Calendar's session cards. Put the border on the element (a thick `border-l-4` on a stay bar, with a solid background). A rounded card keeps a 1px border and puts `strip` in a
 * flat 4px band along its top instead, clipped by its corners, because a thick border bends round them and the tint on a
 * layer inside it, so the grid's weekend and today shading does not show through.
 */
export const TONE_BAR_CLASSES: Record<
    App.Enums.Tone,
    { border: string; tint: string; strip: string }
> = {
    neutral: { border: 'border-border', tint: 'bg-muted', strip: 'bg-border' },
    info: { border: 'border-info', tint: 'bg-info/15', strip: 'bg-info' },
    success: {
        border: 'border-success',
        tint: 'bg-success/15',
        strip: 'bg-success',
    },
    warning: {
        border: 'border-warning',
        tint: 'bg-warning/15',
        strip: 'bg-warning',
    },
    danger: {
        border: 'border-destructive',
        tint: 'bg-destructive/15',
        strip: 'bg-destructive',
    },
};
