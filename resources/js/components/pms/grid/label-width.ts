import type { ScreenSize } from '@/hooks/use-screen-size';

/** The label column of the property's calendars under `lg`, in pixels, so most of the screen is nights. */
const NARROW = { phone: 112, tablet: 160 } as const;

/** The width of a calendar's label column on a screen: `desktop` from `lg`, narrower under it. */
export function labelWidthOn(screen: ScreenSize, desktop: number): number {
    return screen === 'desktop' ? desktop : NARROW[screen];
}
