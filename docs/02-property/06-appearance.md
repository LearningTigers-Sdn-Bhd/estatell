# Appearance

## Purpose

A property picks the colours of its staff app. It picks one **theme package**: a shadcn base colour (the greys) and a theme colour (buttons, links, charts) that change together. Light or dark mode stays each person's own choice.

Decided on 2026-12-04: fixed packages, not separate base and theme pickers, so only six pairs need checking against the status colours.

## Data model

```
property_appearance_settings    one row per property, no row = defaults
  id, property_id (unique FK, cascade)
  theme_package                 ThemePackage, default estatell (CHECK)
  timestamps
```

`navigation_layout` joins this table later, with the [icon rail](../design-system/09-app-shell.md).

## Packages

`ThemePackage` holds `label()`, `description()`, `baseColor()` and `themeColor()`.

| Package            | Base    | Theme   | Chart   |
| ------------------ | ------- | ------- | ------- |
| Estatell (default) | Olive   | Emerald | Emerald |
| Ocean              | Zinc    | Blue    | Blue    |
| Dusk               | Mauve   | Violet  | Violet  |
| Sand               | Taupe   | Indigo  | Indigo  |
| Mist               | Mist    | Sky     | Sky     |
| Graphite           | Neutral | Neutral | Neutral |

- No red, amber or green themes: a button would look like `destructive`, `warning` or `success`.
- The chart colour is always the theme colour.

## What a package changes

| Part         | Tokens                                                                                                                              |
| ------------ | ----------------------------------------------------------------------------------------------------------------------------------- |
| Base colour  | `foreground`, `card`, `popover`, `muted`, `border`, `input`, `ring`, sidebar greys, `grid-*` tints; `background` in dark mode only  |
| Theme colour | `primary`, `accent`, `sidebar-primary`, `chart-1` to `chart-5`, `grid-today*`                                                       |
| Never        | `secondary`, `destructive`, `success`, `warning`, `info`, swatch and category colours, `auth-accent`, `brand-forest`, fonts, radius |

- The values are in `resources/css/theme-packages.css`. They use the same Tailwind palette steps as the default (for example `primary` is step 700 in light and 800 in dark, the charts are 300, 500, 600, 700 and 800). The Neutral theme follows shadcn's neutral theme instead (900 in light, 200 in dark), because a dark grey button would vanish in dark mode.
- In dark mode every base uses the default's translucent white borders (`border`, `input`, `sidebar-border`), so a package's dark mode looks as plain as the default's.
- The `grid-*` tints keep the default's lightness and scale its chroma by the base colour's, at the base colour's hue.
- The file was generated from `node_modules/tailwindcss/theme.css`. Change a value there by the same rule, never by hand-picking a colour.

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
2. `app.blade.php` sets `data-base` and `data-theme` on `<html>` in the first render, so the colours show before React loads.
3. On every Inertia visit, `applyThemePackage` (`resources/js/lib/theme-package.ts`) sets or removes the attributes, so moving to another property or to an account page changes the colours.
4. The same attributes on any element recolour only that element. The Appearance tab uses this for its previews.

## UI

The **Appearance** tab on Settings › Property › Details (`/p/{code}/settings/appearance`, `settings.appearance`), last after Support access. It needs `settings.manage`.

- One radio card per package (`ThemePackageField`, using `ChoiceCards`), three per row. Each card shows the name, the colours (for example "Zinc · Blue") and a small drawing of the app: the sidebar, a button and chart bars, in that package's colours and the viewer's light or dark mode.
- Picking a card only selects it. The floating Save bar saves it (`settings.appearance.update`, `UpdateAppearanceSettings`) with the toast "Theme saved." The whole app changes at once.
- A save that changes nothing writes and logs nothing. A change is logged as `appearance_settings.updated`.
