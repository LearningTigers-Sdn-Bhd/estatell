# Design system: Tokens and typography

Part of the [design system](../design-system.md). Short contract: [DESIGN.md](../../DESIGN.md).

## Tokens

- Use only the preset's **semantic tokens**: `background`, `foreground`, `card`, `popover`, `primary`, `secondary`, `muted`, `accent`, `destructive`, `border`, `input`, `ring`, the sidebar tokens and the chart tokens, plus the added tokens below.
- **Theme packages**: a property's package swaps the base colour (greys, sidebar, `grid-*` tints) and the theme colour (`primary`, `accent`, `sidebar-primary`, charts, `grid-today*`) on its staff pages, through `data-base` and `data-theme` in `resources/css/theme-packages.css`. Status, swatch and category tokens never change. Never name a package colour in a component. See [Appearance](../02-property/06-appearance.md).
- **Status tokens** are added in `resources/css/app.css`: `success`, `warning`, `info`, each with a `-foreground`, in light and dark. `warning` also has `warning-text`, a readable amber for text on a soft warning tint.
- **Auth accent**: `auth-accent` is a faint emerald tint for the auth shell's edge gradient, with separate light and dark values. It is decorative, not a text color. Tailwind exposes it through `--color-auth-accent`.
- **Grid tokens** are added in `resources/css/app.css` for the date grid engine and the calendars built on it. They are named by role, so the hue can change without touching a component:

| Token                                   | Role                                                                         |
| --------------------------------------- | ---------------------------------------------------------------------------- |
| `grid-surface`                          | Cell and plan label background, a soft tint that replaces bright white       |
| `grid-foreground`                       | Prices, plan names and dates inside the grid, a little softer than body text |
| `grid-header`, `grid-header-foreground` | Date header row, and its weekday text                                        |
| `grid-group`                            | Group heading rows, such as room types                                       |
| `grid-line`                             | Borders between cells                                                        |
| `grid-weekend`, `grid-hover`            | Translucent tints for weekend columns and the hovered row and column         |
| `grid-today`, `grid-today-foreground`   | Today's column                                                               |
| `grid-today-soft`                       | Light tint on the cells of today's column                                    |
| `grid-muted-foreground`                 | Secondary text inside the grid                                               |

- Use them as `bg-grid-header`, `text-grid-muted-foreground`, `border-grid-line`. Components inside a grid never use a palette class or a hue name.
- **Swatch tokens** are added in `resources/css/app.css` for colors a property picks, such as the [booking source badge](../12-reservations/11-booking-sources.md#badge). They also colour the icon, border and header tint of the [AI template blocks](../35-ai-assistant/08-ai-templates-admin.md#the-canvas), and the tool icon tiles (`bg-swatch-violet/15`), where a status tone would read as a warning or an error. Ten hues: `swatch-gray`, `swatch-red`, `swatch-orange`, `swatch-amber`, `swatch-green`, `swatch-teal`, `swatch-blue`, `swatch-indigo`, `swatch-violet`, `swatch-pink`, each with a `-foreground`, in light and dark. Light is a mid-tone background (L 0.52) with a near-white foreground; dark is a light background (L 0.76) with a dark foreground (L 0.2), so a badge stays visible on a dark card. Every pair meets 4.5:1 for letters; measured WCAG ratios (light / dark): gray 5.27 / 8.43, red 5.67 / 8.10, orange 5.51 / 8.15, amber 5.34 / 8.34, green 4.97 / 8.79, teal 5.09 / 8.82, blue 5.32 / 8.45, indigo 5.49 / 8.33, violet 5.65 / 8.13, pink 5.74 / 8.00 (green in light is the tightest; re-check any change). `BookingSourceBadge` exports `swatchClasses` and `swatchColorClass()`. The `SwatchColor` enum names them, and a component maps each case to fixed class strings (`bg-swatch-blue text-swatch-blue-foreground`), so Tailwind sees them. They are never used for status: status stays on `Tone`.
- **Category tokens** are added in `resources/css/app.css` to tell many items apart at a glance on a dense grid, such as [room types](../05-rooms/01-room-types.md#colour-and-short-label) on the onboarding room grid. Twelve solid fills, `category-1` to `category-12`, each with a `-foreground` that is white or ink, whichever passes AA. They differ in hue and lightness, so close hues still read apart (blue and navy, red and light pink). The values are the same in light and dark. No teal: it was too close to emerald.

| Token         | Fill (OKLCH)  | Name       | Text  | Contrast |
| ------------- | ------------- | ---------- | ----- | -------- |
| `category-1`  | 0.53 0.12 160 | Emerald    | white | 4.97     |
| `category-2`  | 0.55 0.19 258 | Blue       | white | 4.98     |
| `category-3`  | 0.86 0.17 92  | Amber      | ink   | 12.25    |
| `category-4`  | 0.57 0.24 335 | Fuchsia    | white | 5.11     |
| `category-5`  | 0.80 0.12 228 | Sky        | ink   | 10.33    |
| `category-6`  | 0.56 0.21 25  | Red        | white | 5.18     |
| `category-7`  | 0.80 0.20 140 | Lime       | ink   | 10.72    |
| `category-8`  | 0.54 0.21 298 | Violet     | white | 5.60     |
| `category-9`  | 0.70 0.19 45  | Orange     | ink   | 6.56     |
| `category-10` | 0.40 0.13 265 | Navy       | white | 9.44     |
| `category-11` | 0.86 0.08 355 | Light pink | ink   | 11.87    |
| `category-12` | 0.50 0.08 55  | Brown      | white | 6.16     |

- Ink is `oklch(0.18 0.01 107)`. The closest pair (blue and violet) is 0.138 apart in OKLab. Neighbours in the order differ most, so the first six are emerald, blue, amber, fuchsia, sky and red.
- **Category or swatch.** A swatch is a colour someone picks for a named thing and shows as a badge. A category colour is given by position and fills a cell or tile. Never mix them, and never use either for status.
- A category colour is never the only signal: the item's label is always shown next to or on it.
- Every text pair meets WCAG 2.2 AA (4.5:1) in light and dark, and icons meet 3:1. Check a new pair before you ship it. Amber text on a tint uses `text-warning-text`. Other status colors that fail on a tint get a filled pill (`bg-warning text-warning-foreground`) in place of colored text.
- `weekend` and `hover` are translucent so they lay over any row background. Grid lines are decoration, so they are not held to 3:1.
    - Success badges use a soft (tinted) style. The success color must be clearly different from the emerald primary, so a status never looks like a primary button.
- **Enums drive status colors.** Every PMS enum has:
    - `label()`: the display text.
    - `tone()`: a `Tone` enum case: `neutral`, `info`, `success`, `warning` or `danger`. Data classes send statuses as `BadgeData` (value, label, tone) for `StatusBadge`.
    - `options()`: `list<array{value: string, label: string}>` for pickers.

    They are exported to TypeScript with `spatie/laravel-typescript-transformer`. `StatusBadge` and `EnumSelect` use them.

- **Money, dates and tables** use `tabular-nums`.
- **Not allowed**: palette classes (`red-500`, `slate-*`, `white`), manual `dark:` color overrides, arbitrary values (`w-[137px]`, `#hex`).

## Typography and spacing

- **Fonts**: Geist for headings, applied through `PageHeader` and section headings. Instrument Sans for everything else.
- **Sizes**: Nova's component defaults. No custom type scale until a real need appears.
- **Layout**:
    - `flex` or `grid` with `gap-*`. Never `space-x-*` or `space-y-*`.
    - `size-*` when width and height are equal.
    - `truncate` for single-line overflow.
    - `className` on components is for layout only, never to recolor or restyle them.
- **Overlays** (Dialog, Sheet, Popover) manage their own stacking. No manual `z-index`.
- **Overlay backdrop**: Dialog, AlertDialog, Sheet and Drawer dim the page by 10% with a slight 1.5px blur (`backdrop-blur-2xs`, the `--blur-2xs` theme value), so staff can still read what is behind (asked by a client on 2026-12-09; it was 4px, then 2px).

## App wordmark

- The app layouts use **Estatell**, with a capital **E**, instead of the starter icon and app-name label. The authentication layout is the exception: it uses the landing logo image (see Error-page wordmark).
- `AppLogoIcon` uses the email's font stack: Arial Black, Arial Bold, Arial, sans-serif, with weight 900.
- The `font-wordmark` and `tracking-wordmark` tokens keep the same font and proportional letter spacing at each size. No font download is needed.
- Authentication headers use `text-4xl`. Navigation uses `text-2xl`.
- Admin and partner sidebars use `AppLogo withIcon`: the existing house artwork from `/icon.png` beside the wordmark. Collapsed sidebars show only the house icon. Other layouts keep the text-only wordmark and compact **E**.
- The wordmark uses the semantic `primary` color in both themes and has the accessible name **Estatell**.
- Email branding, error-page artwork and favicons stay unchanged.

## Error-page wordmark

- Use the approved landing-page artwork, not a font recreation or the app icon. The error-page assets live in `public/images/errors/`.
- Light mode uses the original green `wordmark-light.webp`. Dark mode uses `wordmark-dark.svg`, an off-white fill through the original artwork's alpha mask. The letter shapes and transparent boundary stay the same.
- The `--error-wordmark` image URL changes in the existing light and dark theme definitions. The page uses that token, so the correct logo appears before React hydrates. Give it the accessible name **Estatell**.
- These assets apply only to the standalone error page. App layouts use the text wordmark described above. The authentication layout uses the landing navbar logo, `/images/landing/estatell-logo.webp`, so sign-in matches the public site.

## Landing page

- The public landing page (`pages/landing.tsx`, `pages/legal/*`) lives in `resources/js/components/landing/`. It is not a PMS component set, so it has its own folder.
- It uses the same semantic tokens and fonts as the app. Dark sections (hero, check-in, concierge, savings, footer) get the `dark` class on their root, so tokens flip there and no `dark:` overrides are needed. Accent text on a dark section uses `text-chart-1`.
- The landing page has its own tokens, the same in light and dark and only used inside a `dark` section: `services` with `services-line`, `services-sell`, `services-run` and `services-guests` (the More Estatell services calendar), `brand-forest`, the brand green (`#2d4a3e` in the original mock) of the blog tiles and share images, and `footer`, the deep pine of the home page footer. The Pricing section (`plans-steps.tsx`) also uses `footer` as its dark mode background, and a pale mint wash (`bg-primary/7`) in light mode, so it stands apart from the sections above and below it. Text in the footer is `text-foreground`, column titles are `text-chart-1`. Muted text on landing sections uses `text-foreground/70` (light) and `text-foreground/75` (dark), because `muted-foreground` is too faint there.
- Logo fonts: **Poppins 800** for the welcome wordmark and **Archivo Black** for the footer and legal-footer wordmark (`font-poppins`, `font-archivo-black`). They load from Bunny in `vite.config.ts` with preload off, so only the landing page downloads them. The app wordmark keeps `font-wordmark`.
- Hex colors appear only inside the two illustration SVGs (`living-hotel.tsx`, `pin-art.tsx`). They are artwork, not theme colors.
- Motion uses `use-reveal.ts` (IntersectionObserver plus Tailwind classes) and the Web Animations API. There is no GSAP.
- The landing welcome curtain is in the first HTML render, so it appears before the hero. Visitors using reduced motion or browsing without JavaScript see the hero directly. The public navbar shows the signed-in user's name to the left of their avatar. The account menu links to their workspace.
- Public page titles end in `| Estatell`, added by `PageMeta`. Do not write "no commission" or a final Booking Engine fee on public pages: the fee is not final. Write "no OTA commission" and say that a Booking Engine fee applies.
- Share images (`og:image`) live in `public/images/share/{slug}.jpg`, 1200 x 630: `brand-forest` with the logo, service name and tagline on the left, a photo on the right. A new service needs one. If a headline in `services.json` changes, redraw its image. Pages without their own image use `home.jpg`.
- Service pages link to each other through `related` and `features[].link` in `services.json`.
- The home page **Channel Manager** section (`channels.tsx`) shows the flow in isometric line art (`channel-flow.tsx`): a hotel with a HOTEL sign, a laptop with the Estatell logo, and three channel screens, each on a turning dashed floor ring. On `sm` and up they sit side by side on a fading floor grid, with L-shaped wires and dashed leaders down to a row of numbered labels. On a phone they stack on one centre line, the wires run from ring centre to ring centre, and each label sits on a bent callout. The art uses semantic tokens only (`color-mix` for the side faces), so it works in light and dark. The "RM 280" and "New booking" badges ride the wires with SMIL `animateMotion` and fade in and out on each trip. Everything runs only while the drawing is on screen, and stays still with reduced motion. Below it, the OTA logos scroll in a full-width strip that pauses on hover; the hovered logo turns to colour and shows **Connected**. With reduced motion the strip stops and wraps. The section ends with a `dark` card (**Less admin. More control.**, with `BrandGrid`) and three benefit cards with outlined numbers that fill green on hover.
- Service pages end with **More Estatell services** (`more-services.tsx`), before Less OTA. It is flat `bg-services` and drawn as the booking calendar: one row per `menuGroups` entry, 12 day lines, and each other service as a three-day card in its group's colour, with the `related` ones first in their row. A card is the menu icon on the left, then the name over the menu `line`, in `text-footer`. A row with fewer than four cards leaves free days (`looseStarts`). Below `lg` it shows one group at a time: previous and next buttons around the group name, or a swipe, with full-width cards (two columns from `sm`). The buttons go round, and the height stays that of the tallest group. All links stay in the HTML. Motion: the bookings fill from left to right, row by row, the first time the section scrolls into view (`useBookingsFill`, about 0.9s; only the first group below `lg`), and the buttons slide the new group's cards in one by one (`slideBookingsIn`). A swipe adds nothing. With reduced motion the cards are there at once and the group changes at once. The `/for/` pages use the smaller `RecommendedServices` from the same file: one row with their four `related` services, in the same colours and with the same opening animation. These cards show the longer `blurb`, with the icon above the name from `lg`, and all four stay in view on a phone.
- The navbar's **Services** menu is a three-column panel (Sell rooms, Run your hotel, Guests; `menuGroups` in `services.ts`), centred in the header so it fits a laptop screen. Each service sets `menu` in `services.json`: its `group`, an `icon` (a lucide name listed in `menuIcons` in `menu-icons.ts`) and a short `line`. A tile is `bg-primary/10 text-primary`; hover is `bg-muted`. The last column ends with a **Talk to us** card (`/contact`): a `bg-primary/10` tile with the round concierge face from `contact-concierge.webp`, "Not sure where to start?" and "Talk to us →", so the columns end level. The panel fades and slides down 0.5rem in 200ms and the chevron turns (none with reduced motion); while closed it stays in the page as `invisible` and `inert`, because `hidden` cannot animate. The phone menu keeps a plain list under the same group labels, and opens with the same fade and slide. A new service needs a `menu` entry; keep the columns 4, 4, 3 plus Talk to us.
- The **Who it's for** menu sits after Services and works the same way: one `openMenu` state, so opening one panel closes the other. Its panel has the same width (`max-w-4xl`) and no group labels: the five `/for/` pages in three columns, then the same **Talk to us** card as the sixth cell. Each page sets `menu` (an `icon` in `menuIcons` and a short `line`, the same words as its share card) in `audiences.json`. Rows, tiles and the card are the shared `MenuItem` and `TalkToUsCard` in `navbar.tsx`. The phone menu lists the pages under a "Who it's for" label after the service groups.
- Home page dark mode: the Platform section (`platform.tsx`) is `bg-card` with `rounded-t-4xl` and a top border, pulled 2rem over the hero, so the two parts read apart. The Channel Manager drawing (`channel-flow.tsx`) draws its lines at 55% foreground and its floor grid at 15% (`--cf-ink`, `--cf-grid`). In dark mode the Channels section is `bg-background` with `bg-card` benefit cards (hover numeral in `chart-1`), and the OTA strip keeps the page colour, so it reads as lines only. The OTA logos are always in full colour; in dark mode `invert hue-rotate-180 mix-blend-screen` removes their white box (the strip needs a solid background for the blend). Hover lifts the logo, shows Connected and pauses the strip. The Get started section (`#start` in `plans-steps.tsx`) uses `chart-1` in dark mode for its green text and icons, and `bg-chart-1` with `text-background` for the first step circle and the walkthrough button. The landing accordions (Platform features, service and audience FAQs) share `LandingAccordion` (`components/landing/accordion.tsx`, landing only, on Base UI). They use `chart-1` in dark mode for the open title, the hover and the icon, because `primary` is too dark to read on the dark card. Panels slide open in 300 ms (off for reduced motion). An invisible copy of the closed rows and the tallest answer shares the list's grid cell, so the list keeps its tallest height at every width and the section does not jump. One item is always open: opening another closes it, and the open one cannot be closed.
- The **Self check-in kiosk** section (`kiosk.tsx`) puts the copy and the steps on the left and the photo on the right. It has more room than most sections: `py-16`, `sm:py-20`, `lg:py-28`, the same as Get started (`#start`) and the Channel Manager section (`#channels`). On `lg` the photo fills the full height of the left column (`object-cover`); on a phone it is 4:5 and sits between the copy and the steps. The disclaimer is a `bg-background/80` blurred pill on the photo, one sentence per line on a phone. The steps are a numbered rail: solid line and numbered circles for the three guest steps, then a dashed line into a dashed sync circle for **Connected to your PMS**, with an **Automatic** pill (the Get started tag style). Dark mode uses `chart-1` for the green text, icons and pill.
- The `/for/` banner (`audience-page.tsx`) is dark in both modes, like the home hero: `bg-background` inside a `dark` section, white text, the second headline line in `chart-1`. It has a fixed height (`h-150`, `sm:h-140`, `lg:h-150`, navbar included), and the photo starts under the navbar (`top-18`). Below `lg` the photo fills the banner with the copy at the bottom. From `lg` it is two columns, the photo in the right 7/12 to the screen edge. The gradients use `background` at set strengths: below `sm` one from the bottom, from `sm` the hero's two layers, from `lg` one from the left edge and a light one from the bottom. In dark mode the short answer section below is `bg-card` with `rounded-t-4xl` and a top border, pulled 2rem over the banner, like the home page Platform section.
- The **Pricing** section (`#plans` in `plans-steps.tsx`) has the most vertical room on the page: `py-20`, `sm:py-24`, `lg:py-32`. The FAQ sections on the service and audience pages (`#faq`) use the same room.
- The home page ends with two separate full-width parts in `closing.tsx`, without `Container`. **Less OTA. More direct.** (`#contact`) is `bg-muted` (`bg-card` in dark mode, with `text-chart-1` for "More direct." and a `bg-chart-1` button, like the hero), with the copy on the left and a photo to the right edge (below the copy on a phone). The **footer** is `bg-footer`, flat, with no gradient: Talk to us with copy buttons, the three `menuGroups`, Who it's for and Company in columns (six on `xl`, three on `md`, two on a phone), then the legal row (on a phone a Legal column beside Company) and the outline **Estatell** wordmark from content edge to content edge (`26.8cqw`, `leading-[0.78]`, moved 0.028em left because the font's side gaps are uneven). The wordmark has no fill and no hover colour. The whole word rises as the visitor scrolls down and sinks as they scroll up (`useScrollRise`; none with reduced motion). A new service or audience page appears in its column by itself.
- Standard utilities come first. A few layout values stay arbitrary because no scale step matches: `clamp()` headings, `cqw` units inside the illustrations, safe-area padding, some `grid-cols-[...]` ratios, and the blog glow and grid (`BrandGrid` in `brand-grid.tsx`, used by the no-cover tile and the post header: a radial gradient of `--color-chart-1` and a 1px `--color-foreground` grid with a radial mask, both built from tokens), and in the Channel Manager section the logo strip's edge fade (`mask-image`) and marquee, and the outlined benefit numbers (`-webkit-text-stroke`), all in the `<style>` block of `channels.tsx`. Keep new ones inside `components/landing/` and only when the standard scale looks wrong.
