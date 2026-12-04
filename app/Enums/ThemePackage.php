<?php

namespace App\Enums;

/**
 * The colours a property's staff app uses: a shadcn base colour (the greys) and a theme colour (buttons, links,
 * charts) that change together. Red, amber and green themes are left out, so a button never looks like a status; Rose
 * uses Tailwind's pink, which sits further from the delete red than rose. High contrast adds stronger text and
 * borders for screens that wash colours out.
 * The CSS for each colour is in resources/css/theme-packages.css. See docs/02-property/06-appearance.md.
 */
enum ThemePackage: string
{
    case Estatell = 'estatell';
    case Ocean = 'ocean';
    case Dusk = 'dusk';
    case Sand = 'sand';
    case Mist = 'mist';
    case Graphite = 'graphite';
    case Rose = 'rose';
    case HighContrast = 'high_contrast';

    public function label(): string
    {
        return match ($this) {
            self::Estatell => __('Estatell'),
            self::Ocean => __('Ocean'),
            self::Dusk => __('Dusk'),
            self::Sand => __('Sand'),
            self::Mist => __('Mist'),
            self::Graphite => __('Graphite'),
            self::Rose => __('Rose'),
            self::HighContrast => __('High contrast'),
        };
    }

    /** The colours under the package name on the Appearance tab, such as "Zinc · Blue". */
    public function description(): string
    {
        return match ($this) {
            self::Estatell => __('Olive · Emerald · Default'),
            self::Ocean => __('Zinc · Blue'),
            self::Dusk => __('Mauve · Violet'),
            self::Sand => __('Taupe · Indigo'),
            self::Mist => __('Mist · Sky'),
            self::Graphite => __('Neutral'),
            self::Rose => __('Stone · Pink'),
            self::HighContrast => __('Strong text and borders'),
        };
    }

    /** The shadcn base colour: background, text, borders, sidebar and grid tints. */
    public function baseColor(): string
    {
        return match ($this) {
            self::Estatell => 'olive',
            self::Ocean => 'zinc',
            self::Dusk => 'mauve',
            self::Sand => 'taupe',
            self::Mist => 'mist',
            self::Graphite, self::HighContrast => 'neutral',
            self::Rose => 'stone',
        };
    }

    /** The shadcn theme colour: primary, accent, sidebar primary, charts and the grid's today column. */
    public function themeColor(): string
    {
        return match ($this) {
            self::Estatell => 'emerald',
            self::Ocean => 'blue',
            self::Dusk => 'violet',
            self::Sand => 'indigo',
            self::Mist => 'sky',
            self::Graphite => 'neutral',
            self::Rose => 'pink',
            self::HighContrast => 'emerald',
        };
    }

    /** Whether the package adds the stronger text, borders and buttons of `data-contrast="high"`. */
    public function isHighContrast(): bool
    {
        return $this === self::HighContrast;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $package): array => ['value' => $package->value, 'label' => $package->label()],
            self::cases(),
        );
    }
}
