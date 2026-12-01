/**
 * The border and the tint of each tone for a bar or card in a grid: the Timeline's stay bars and the Activity
 * Calendar's session cards. Put the border on the element (a thick `border-l-4` on a stay bar, `border-t-4` on a card, with a solid background) and the tint on a
 * layer inside it, so the grid's weekend and today shading does not show through.
 */
export const TONE_BAR_CLASSES: Record<
    App.Enums.Tone,
    { border: string; tint: string }
> = {
    neutral: { border: 'border-border', tint: 'bg-muted' },
    info: { border: 'border-info', tint: 'bg-info/15' },
    success: { border: 'border-success', tint: 'bg-success/15' },
    warning: { border: 'border-warning', tint: 'bg-warning/15' },
    danger: { border: 'border-destructive', tint: 'bg-destructive/15' },
};
