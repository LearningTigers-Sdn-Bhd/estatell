# Appearance

## Purpose

A property picks the colours of its staff app. It picks one **theme package**: a shadcn base colour (the greys) and a theme colour (buttons, links, charts) that change together. Light or dark mode stays each person's own choice.

Decided on 2026-12-04: fixed packages, not separate base and theme pickers, so only a few pairs need checking against the status colours. Rose and High contrast were added the same day.

## Data model

```
property_appearance_settings    one row per property, no row = defaults
  id, property_id (unique FK, cascade)
  theme_package                 ThemePackage, default estatell (CHECK, 8 values)
  timestamps
```

There is no navigation layout setting: every property uses the [area rail](../design-system/09-app-shell.md#area-rail-and-flyout) (decided 2026-12-04).

## Packages

`ThemePackage` holds `label()`, `description()`, `baseColor()`, `themeColor()` and `isHighContrast()`.

| Package            | Base    | Theme   | Chart   |
| ------------------ | ------- | ------- | ------- |
| Estatell (default) | Olive   | Emerald | Emerald |
| Ocean              | Zinc    | Blue    | Blue    |
| Dusk               | Mauve   | Violet  | Violet  |
| Sand               | Taupe   | Indigo  | Indigo  |
| Mist               | Mist    | Sky     | Sky     |
| Graphite           | Neutral | Neutral | Neutral |
| Rose               | Stone   | Pink    | Pink    |
| High contrast      | Neutral | Emerald | Emerald |

- No red, amber or green themes: a button would look like `destructive`, `warning` or `success`. Rose uses Tailwind's pink: true rose (hue 17°) sits only 10° from the delete red (27°).
- The chart colour is always the theme colour.

## What a package changes

| Part         | Tokens                                                                                                                              |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| Base colour  | `foreground`, `card`, `popover`, `muted`, `border`, `input`, `ring`, sidebar greys, `grid-*` tints; `background` in dark mode only  |
| Theme colour | `primary`, `accent`, `sidebar-primary`, `chart-1` to `chart-5`, `grid-today*`, and through `primary` the area rail (`rail-*`)       |
| Never        | `secondary`, `destructive`, `success`, `warning`, `info`, swatch and category colours, `auth-accent`, `brand-forest`, fonts, radius |

- The values are in `resources/css/theme-packages.css`. They use the same Tailwind palette steps as the default (for example `primary` is step 700 in light and 800 in dark, the charts are 300, 500, 600, 700 and 800). The Neutral theme follows shadcn's neutral theme instead (900 in light, 200 in dark), because a dark grey button would vanish in dark mode.
- **Rail colour.** The staff area rail (`--rail`, `--rail-foreground`, `--rail-accent`, declared in `app.css` on `:root` and `[data-theme]`) is the package's `primary` with its `primary-foreground` labels; the active area is `color-mix(in oklch, var(--rail) 80%, black)`. Graphite and High contrast have a light primary in dark mode, so their dark blocks set their own rail: neutral 800 and emerald 800 with white labels. `tests/Unit/Property/RailContrastTest.php` keeps every label at 4.5:1 or more on the rail and on the active block, in light and dark mode. This is a strict rule, unlike the microsite.
- In dark mode every base uses the default's translucent white borders (`border`, `input`, `sidebar-border`), so a package's dark mode looks as plain as the default's.
- The `grid-*` tints keep the default's lightness and scale its chroma by the base colour's, at the base colour's hue.
- The file was generated from `node_modules/tailwindcss/theme.css`. Change a value there by the same rule, never by hand-picking a colour.

## High contrast

For screens that wash colours out, such as an old reception laptop. It is a package, not a personal setting, because the shared screen is the problem. It sets `data-contrast="high"` on top of Neutral and Emerald. Its CSS blocks come last, so they win.

| Token                                          | Light                   | Dark                    |
| ---------------------------------------------- | ----------------------- | ----------------------- |
| `background`, `foreground`                     | Pure white, pure black  | Pure black, pure white  |
| `card`, `popover`                              | Pure white              | Neutral 900             |
| `muted-foreground`, grid header and muted text | Neutral 700             | Neutral 300             |
| `border`, `input`, `sidebar-border`            | Neutral 400             | White 20% (`input` 25%) |
| `grid-line`                                    | Neutral 400             | White 25%               |
| `primary`, `accent`, `sidebar-primary`, `ring` | Emerald 800, white text | Emerald 400, black text |

Borders stay soft (decided 2026-12-04, option B): twice the normal dark border, not a bright outline. The text, grey text and buttons carry the contrast. The dark block sets every token the light block sets, so no light value shows in dark mode.

## Where it applies

| Screen                                                 | Colours                |
| ------------------------------------------------------ | ---------------------- |
| Staff pages under `/p/{code}` (`EnsurePropertyAccess`) | The property's package |
| Company portal                                         | Always default         |
| Sign-in and other auth pages                           | Always default         |
| Concierge and other guest pages                        | Always default         |
| Admin, partner, owner and account pages                | Always default         |
| Microsite                                              | Its own `main_color`   |
| Wordmark, emails, error pages, PDFs                    | Unchanged              |

## How it shows

1. `HandleInertiaRequests` shares `themePackage` (`ThemePackageData`) on staff pages under `/p/{code}`. It is null for the default package and on every other page.
2. `app.blade.php` sets `data-base`, `data-theme` and, for High contrast, `data-contrast` on `<html>` in the first render, so the colours show before React loads.
3. On every Inertia visit, `applyThemePackage` (`resources/js/lib/theme-package.ts`) sets or removes the attributes, so moving to another property or to an account page changes the colours.
4. The same attributes on any element recolour only that element. The Appearance tab uses this for its previews.

## UI

The **Appearance** tab on Settings › Property › Details (`/p/{code}/settings/appearance`, `settings.appearance`), last after Support access. It needs `settings.manage`.

- One radio card per package (`ThemePackageField`, using `ChoiceCards`), eight cards, four per row on wide screens and two on tablets. Each card shows the name, the colours (for example "Zinc · Blue") and a small drawing of the app: the area rail (logo, four areas, the first one active), a button and chart bars, in that package's colours and the viewer's light or dark mode.
- Picking a card only selects it. The floating Save bar saves it (`settings.appearance.update`, `UpdateAppearanceSettings`). The server answers with `Inertia::location`, so the page reloads in full in the new colours, and the toast "Theme saved." shows after the reload. The unsaved changes guard does not ask "Leave site?" while a save is in flight, so the reload is quiet.
- A save that changes nothing writes and logs nothing. A change is logged as `appearance_settings.updated`.
